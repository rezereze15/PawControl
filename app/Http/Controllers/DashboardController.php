<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreAppointmentRequest;
use App\Models\Appointment;
use App\Models\Billing;
use App\Models\BillingItem;
use App\Models\MedicalRecord;
use App\Models\MedicalRecordAmendment;
use App\Models\MedicalRecordFile;
use App\Models\MedicalSupply;
use App\Models\MedicalSupplyBatch;
use App\Models\Pet;
use App\Models\Role;
use App\Models\Service;
use App\Models\SupplyStockMovement;
use App\Models\User;
use App\Support\OwnerHome;
use App\Support\PaymentHistory;
use App\Support\RegistrationRules;
use App\Support\SalesReport;
use App\Support\StaffActivity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

class DashboardController extends Controller
{
    /** Clinic clock times are sent without an offset, so browsers show them exactly as saved. */
    private const CLINIC_TIME = 'Y-m-d\TH:i:s';

    /** Relations a medical record needs for recordVisit(), loaded up front (no N+1 queries). */
    private const RECORD_RELATIONS = ['appointment', 'creator:id,name', 'veterinarian:id,name', 'services', 'supplies', 'files'];

    public function redirect(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user->role === null) {
            // Roles live in the `roles` table, linked by users.roleID. Without that column
            // the database is missing the roles migration (2026_11_15_000000).
            throw new RuntimeException(array_key_exists('roleID', $user->getAttributes())
                ? "User #{$user->id} has no valid role (roleID {$user->roleID})."
                : 'This database has not been migrated for roles: the users table has no roleID column. Run `php artisan migrate`, and check DB_CONNECTION in .env points to the database you expect (it is currently ['.config('database.default').']).');
        }

        return redirect()->route('dashboard.role', ['role' => $user->role]);
    }

    public function show(Request $request, string $role): Response|RedirectResponse
    {
        $user = $request->user();

        if ($user->role !== $role) {
            return redirect()->route('dashboard');
        }

        // Google sign-up that still needs username/phone/address: send only what the
        // "complete your profile" modal needs. No dashboard data until it's saved.
        if (! $user->hasCompleteProfile()) {
            return Inertia::render('Dashboard', [
                'role' => $role,
                'username' => $user->name,
                'profile' => [
                    'name' => $user->name,
                    'email' => $user->email,
                    'photoUrl' => $user->profilePhotoUrl(),
                ],
                'profileCompletion' => [
                    'email' => $user->email,
                    ...RegistrationRules::splitName($user->name),
                ],
            ]);
        }

        $props = [
            'role' => $role,
            'username' => $user->name,
            'profile' => $this->profile($user),
        ];

        $props += match ($role) {
            'customer' => $this->customerProps($user),
            'clerk' => $this->clerkProps(),
            'veterinarian' => $this->veterinarianProps($user),
            'owner' => $this->ownerProps($request),
            'admin' => $this->adminProps(),
            default => [],
        };

        return Inertia::render('Dashboard', $props);
    }

    /** @return array<string, mixed> */
    private function profile(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'username' => $user->username,
            'email' => $user->email,
            'phone' => $user->phone,
            'address' => $user->address,
            'role' => $user->role,
            'photoUrl' => $user->profilePhotoUrl(),
        ];
    }

    /**
     * Each prop is wrapped in fn () so a save can reload only what it changed
     * (e.g. `only: ['pets']` after adding a pet) instead of the whole dashboard.
     *
     * @return array<string, mixed>
     */
    private function customerProps(User $user): array
    {
        // Loaded once, by reference, and shared by the three appointment props below.
        $loaded = null;
        $appointments = function () use (&$loaded, $user): Collection {
            return $loaded ??= Appointment::query()
                ->with(['pet', 'medicalRecord.billing'])
                ->where('user_id', $user->getAuthIdentifier())
                ->orderBy('app_date_time')
                ->get();
        };

        $toArray = fn (Appointment $appointment) => [
            'id' => $appointment->id,
            'referenceNumber' => $appointment->reference_number,
            'pet' => $appointment->pet?->petName ?? 'Unknown pet',
            'species' => $appointment->pet?->species,
            'breed' => $appointment->pet?->breed,
            'photoUrl' => $this->petPhotoUrl($appointment->pet),
            'serviceType' => $appointment->service_type,
            'notes' => $appointment->notes,
            'startsAt' => $appointment->app_date_time->format(self::CLINIC_TIME),
            'status' => $appointment->status,
            'rejectionReason' => $appointment->rejection_reason,
            'proofUrl' => $appointment->proofUrl(),
            'proofIsPdf' => $appointment->proofIsPdf(),
            // The receipt is emailed when the clerk marks the bill paid (BillingController::markPaid).
            'receiptEmailed' => (bool) $appointment->medicalRecord?->billing?->isPaid(),
            'receiptNumber' => $appointment->medicalRecord?->billing?->isPaid() ? $appointment->medicalRecord->billing->receiptNumber() : null,
        ];

        $isUpcoming = fn (Appointment $appointment) => $appointment->app_date_time->greaterThanOrEqualTo(Appointment::clinicNow())
            && ! in_array($appointment->status, [Appointment::STATUS_REJECTED, Appointment::STATUS_CANCELLED], true);

        return [
            'owner' => [
                ...$user->only(['name', 'phone', 'email', 'address']),
                // Pre-fills the booking's authorized representative with the owner's own name.
                ...collect(RegistrationRules::splitName($user->name))->only(['first_name', 'last_name'])->all(),
            ],
            // The booking page checks/shrinks the proof of payment against this before upload.
            'proofMaxKb' => StoreAppointmentRequest::proofMaxKb(),
            'customerAppointments' => fn () => $appointments()->map($toArray)->values(),
            // Only records of pets this user owns (not every visit they booked).
            'medicalRecords' => fn () => $this->medicalRecordsByPet(
                MedicalRecord::query()->whereHas('pet', fn ($query) => $query->where('petOwnerID', $user->getAuthIdentifier())),
                forPetOwner: true,
            ),
            'incomingAppointment' => function () use ($appointments, $isUpcoming, $toArray) {
                $incoming = $appointments()->first($isUpcoming);

                return $incoming ? $toArray($incoming) : null;
            },
            'upcomingAppointmentCount' => fn () => $appointments()->filter($isUpcoming)->count(),
            // Payment History tab: down payments and clinic bills for pets this user owns.
            'paymentHistory' => fn () => PaymentHistory::forOwner($user),
            'pets' => fn () => $user->pets()
                ->get(['petID', 'petName', 'species', 'breed', 'age', 'sex', 'dateOfBirth', 'weight', 'photo_path'])
                ->map(fn (Pet $pet) => [
                    'id' => $pet->petID,
                    'name' => $pet->petName,
                    'species' => $pet->species,
                    'breed' => $pet->breed,
                    'age' => $pet->age,
                    'sex' => $pet->sex,
                    'dateOfBirth' => $pet->dateOfBirth?->toDateString(),
                    'weight' => $pet->weight,
                    'photoUrl' => $this->petPhotoUrl($pet),
                ]),
            // Only active services the admin marked "Show in booking" (Manage Services page).
            'bookableServices' => fn () => Service::query()
                ->where('is_active', true)
                ->where('show_in_booking', true)
                ->orderBy('name')
                ->get(['name', 'price'])
                ->map(fn (Service $service) => ['name' => $service->name, 'price' => $service->price]),
        ];
    }

    /**
     * Lazy like customerProps(): accepting or rejecting reloads only the lists it changes.
     *
     * @return array<string, mixed>
     */
    private function clerkProps(): array
    {
        // Loaded once, by reference, and shared by the list and the home cards.
        $loaded = null;
        $appointments = function () use (&$loaded): Collection {
            return $loaded ??= Appointment::query()
                ->with(['pet', 'user', 'reviewer:id,name', 'creator:id,name', 'medicalRecord:id,appointment_id,status'])
                ->where('app_date_time', '>=', Appointment::clinicNow()->startOfDay())
                ->where('status', '!=', Appointment::STATUS_CANCELLED)
                ->orderBy('app_date_time')
                ->get()
                ->map(fn (Appointment $appointment) => [
                    'id' => $appointment->id,
                    'referenceNumber' => $appointment->reference_number,
                    'paymentMethod' => Appointment::PAYMENT_METHODS[$appointment->payment_method] ?? null,
                    'owner' => $appointment->ownerName(),
                    'phone' => $appointment->ownerPhone() ?? '',
                    'email' => $appointment->ownerEmail() ?? '',
                    'representative' => trim($appointment->ar_first_name.' '.$appointment->ar_last_name),
                    'pet' => $appointment->pet?->petName ?? 'Unknown pet',
                    'petId' => $appointment->pet_id,
                    'species' => $appointment->pet?->species,
                    'breed' => $appointment->pet?->breed,
                    'petAge' => $appointment->pet?->age,
                    'petDateOfBirth' => $appointment->pet?->dateOfBirth?->toDateString(),
                    'photo' => $this->petPhotoUrl($appointment->pet),
                    // Server-side day/time checks so "today"/"tomorrow" match the app clock.
                    'day' => $appointment->app_date_time->toDateString(),
                    'hasStarted' => $appointment->app_date_time->lessThanOrEqualTo(Appointment::clinicNow()),
                    'date' => $appointment->app_date_time->format('M j, Y'),
                    'time' => $appointment->app_date_time->format('g:i A'),
                    'startsAt' => $appointment->app_date_time->format(self::CLINIC_TIME),
                    'type' => $appointment->service_type ?? 'Appointment',
                    'notes' => $appointment->notes,
                    'status' => $appointment->status,
                    'rejectionReason' => $appointment->rejection_reason,
                    'reviewedBy' => $appointment->reviewer?->name,
                    'reviewedAt' => $appointment->reviewed_at?->toIso8601String(),
                    // Saved as the real moment it was sent; shown on the clinic's (Philippine) clock.
                    'reminderSentAt' => $appointment->reminder_sent_at?->timezone(config('app.clinic_timezone'))->format('M j, Y, g:i A'),
                    'paymentAmount' => $appointment->is_emergency ? 0 : Appointment::DOWN_PAYMENT,
                    'proofUrl' => $appointment->proofUrl(),
                    'proofIsPdf' => $appointment->proofIsPdf(),
                    ...$this->emergencyFields($appointment),
                    ...$this->visitFields($appointment),
                    'createdBy' => $appointment->creator?->name,
                ]);
        };

        return [
            'upcomingAppointments' => $appointments,
            'clerkHome' => fn () => $this->clerkHomeStats($appointments()),
            // The records the clerk's accepted appointments created (same list the vets see),
            // without amendments: corrections are between the vets and the clinic owner.
            'patientRecords' => fn () => $this->medicalRecordsByPet(MedicalRecord::query(), withAmendments: false),
            'billings' => fn () => $this->upcomingBillings(),
        ];
    }

    /**
     * Every bill, newest first: one per completed medical record, created when the vet
     * marked it completed. Paid ones stay listed with their Paid status (the list's
     * Status filter separates them). Shaped for the clerk's Billings list and receipt.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function upcomingBillings(): Collection
    {
        return Billing::query()
            ->with(['items', 'veterinarian:id,name', 'payer:id,name', 'medicalRecord.pet', 'medicalRecord.appointment.user', 'medicalRecord.appointment.pet'])
            ->latest('issued_at')
            ->latest('id')
            ->get()
            ->map(function (Billing $billing) {
                $record = $billing->medicalRecord;
                $appointment = $record->appointment;

                return [
                    'id' => $billing->id,
                    'receiptNo' => $billing->receiptNumber(),
                    'dateIssued' => $billing->issued_at->toDateString(),
                    'medicalRecordId' => $record->id,
                    'petId' => $record->pet_id,
                    'pet' => $record->pet?->petName ?? 'Unknown pet',
                    'photo' => $this->petPhotoUrl($record->pet),
                    'owner' => $appointment?->ownerName() ?? 'Unknown owner',
                    'email' => $appointment?->ownerEmail() ?? '',
                    'phone' => $appointment?->ownerPhone() ?? '',
                    'species' => $record->pet?->species,
                    'breed' => $record->pet?->breed,
                    'type' => $record->service_type ?? 'Appointment',
                    // The attending vet: the one who completed the diagnosis.
                    'veterinarian' => $billing->veterinarian?->name,
                    'status' => $billing->status,
                    'lastVisit' => $record->visit_date->toDateString(),
                    'items' => $billing->items->map(fn (BillingItem $item) => [
                        'id' => $item->id,
                        'description' => $item->description,
                        'qty' => $item->quantity,
                        'unitPrice' => (float) $item->unit_price,
                    ])->values(),
                    'others' => [],
                    'discount' => (float) $billing->discount,
                    // Paid online at booking; the clerk collects the total minus this.
                    'downPayment' => (float) $billing->down_payment,
                    'notes' => $billing->notes ?? '',
                    'referenceNumber' => $billing->reference_number ?? '',
                    // Clerk's records only: not sent to the owner, printed or emailed.
                    'paymentMethod' => $billing->payment_method ?? '',
                    'paidAt' => $billing->paid_at?->toDateString(),
                    'paidBy' => $billing->payer?->name,
                    'amountPaid' => $billing->amount_paid === null ? null : (float) $billing->amount_paid,
                ];
            })
            ->values();
    }

    /**
     * Numbers for the clerk home cards.
     *
     * @param  Collection<int, array<string, mixed>>  $appointments  clerk rows from today on (not cancelled)
     * @return array<string, mixed>
     */
    private function clerkHomeStats(Collection $appointments): array
    {
        $counts = $this->countsInOneQuery([
            'totalPatients' => Pet::query(),
            // Pets have no created_at, so a "new patient" is a pet whose first-ever
            // appointment was booked this month.
            'newPatientsThisMonth' => DB::query()->fromSub(
                Appointment::query()
                    ->select('pet_id')
                    ->groupBy('pet_id')
                    ->havingRaw('MIN(created_at) >= ?', [now()->startOfMonth()]),
                'new_patients',
            ),
            // Bills waiting to be settled: created when a vet completes a visit (same as the Billings list).
            'upcomingBilling' => Billing::query()->where('status', '!=', Billing::STATUS_PAID),
        ]);

        $active = $appointments->where('status', '!=', Appointment::STATUS_REJECTED);
        $confirmed = $active->where('status', Appointment::STATUS_CONFIRMED);

        return [
            'today' => Appointment::clinicNow()->toDateString(),
            'tomorrow' => Appointment::clinicNow()->addDay()->toDateString(),
            'totalPatients' => $counts['totalPatients'],
            'newPatientsThisMonth' => $counts['newPatientsThisMonth'],
            // Upcoming (today onward), excluding rejected ones.
            'upcomingAppointments' => $active->count(),
            'pendingAppointments' => $active->where('status', Appointment::STATUS_PENDING)->count(),
            'upcomingBilling' => $counts['upcomingBilling'],
            // Emergency walk-ins skip the online down payment.
            'downPaymentsReceived' => $confirmed->where('isEmergency', false)->count() * Appointment::DOWN_PAYMENT,
        ];
    }

    /**
     * Lazy like clerkProps(): the vet's actions reload only the props they change
     * (e.g. selecting a record doesn't rebuild the diagnosis form's service list).
     *
     * @return array<string, mixed>
     */
    private function veterinarianProps(User $user): array
    {
        // "Today" is the clinic's date (Asia/Manila), not the server's (UTC). Booked times are
        // stored as clinic wall-clock time, so compare dates directly.
        $clinicToday = now(config('app.clinic_timezone'))->toDateString();

        // Veterinarian Appointments module: every clerk-accepted appointment (emergency walk-ins
        // included) from today on, soonest first. Earlier ones whose record nobody has selected
        // yet stay listed too (they sort first), since Appointments is the only place to select them.
        // Loaded once, by reference, and shared by the props below.
        $loaded = null;
        $queue = function () use (&$loaded, $clinicToday): Collection {
            return $loaded ??= Appointment::query()
                // The owner's name and phone come from `user` (or the walk-in fields on the pet).
                ->with(['pet', 'user', 'medicalRecord:id,appointment_id,status,veterinarian_id', 'medicalRecord.veterinarian:id,name'])
                ->where('status', Appointment::STATUS_CONFIRMED)
                ->where(fn (Builder $query) => $query
                    // A plain range (not DATE(...)) so the database can use the app_date_time index.
                    ->where('app_date_time', '>=', $clinicToday.' 00:00:00')
                    ->orWhereHas('medicalRecord', fn (Builder $record) => $record->where('status', MedicalRecord::STATUS_UPCOMING)))
                ->orderBy('app_date_time')
                ->orderBy('id')
                ->get();
        };

        // Accepted appointments from today on (home cards, notifications): a subset of the queue.
        $confirmed = fn (): Collection => $queue()
            ->filter(fn (Appointment $appointment) => $appointment->app_date_time->toDateString() >= $clinicToday)
            ->values();

        $row = fn (Appointment $appointment) => [
            'id' => $appointment->id,
            'petId' => $appointment->pet_id,
            'pet' => $appointment->pet?->petName ?? 'Unknown pet',
            'species' => $appointment->pet?->species,
            'breed' => $appointment->pet?->breed,
            'petAge' => $appointment->pet?->age,
            'petDateOfBirth' => $appointment->pet?->dateOfBirth?->toDateString(),
            'photo' => $this->petPhotoUrl($appointment->pet),
            // Server-side day so "today"/"tomorrow" match the app clock.
            'day' => $appointment->app_date_time->toDateString(),
            'owner' => $appointment->ownerName(),
            'phone' => $appointment->ownerPhone() ?? '',
            'date' => $appointment->app_date_time->format('M j, Y'),
            'time' => $appointment->app_date_time->format('g:i A'),
            'startsAt' => $appointment->app_date_time->format(self::CLINIC_TIME),
            'type' => $appointment->service_type ?? 'Appointment',
            'notes' => $appointment->notes,
            'status' => $appointment->status,
            ...$this->emergencyFields($appointment),
            ...$this->visitFields($appointment),
            // Who selected the linked record, so the list can say "You" / "Dr. …".
            'visitVeterinarianId' => $appointment->medicalRecord?->veterinarian_id,
            'visitVeterinarian' => $appointment->medicalRecord?->veterinarian?->name,
        ];

        return [
            'vetHome' => fn () => $this->vetHomeStats($confirmed(), $user->id, $clinicToday),
            'confirmedAppointments' => fn () => $confirmed()->map($row)->values(),
            'vetAppointments' => fn () => $queue()->map($row)->values(),
            'clinicToday' => $clinicToday,
            // Every medical record (one per accepted appointment), grouped by pet.
            'patientRecords' => fn () => $this->medicalRecordsByPet(MedicalRecord::query()),
            'recordOptions' => fn () => $this->recordOptions(),
        ];
    }

    /**
     * Numbers for the veterinarian home cards, all from the database.
     *
     * @param  Collection<int, Appointment>  $confirmed  confirmed appointments from today on
     * @param  int  $vetId  the logged-in vet, for "Mine today"
     * @param  string  $clinicToday  the clinic's date (Y-m-d), so the cards match the Appointments module
     * @return array<string, mixed>
     */
    private function vetHomeStats(Collection $confirmed, int $vetId, string $clinicToday): array
    {
        // A plain range (not DATE(...)), so the column is compared as stored, with no per-row function.
        $today = MedicalRecord::query()
            ->where('visit_date', '>=', $clinicToday.' 00:00:00')
            ->where('visit_date', '<', Carbon::parse($clinicToday)->addDay()->toDateString().' 00:00:00')
            ->get(['status', 'veterinarian_id']);

        $counts = $this->countsInOneQuery([
            // Patients = pets with at least one medical record; "new" = first record this month.
            'totalPatients' => MedicalRecord::query()->selectRaw('COUNT(DISTINCT pet_id)'),
            'newPatientsThisMonth' => DB::query()->fromSub(
                MedicalRecord::query()
                    ->select('pet_id')
                    ->groupBy('pet_id')
                    ->havingRaw('MIN(created_at) >= ?', [now()->startOfMonth()]),
                'new_patients',
            ),
            // Diagnoses in progress on any day (e.g. started yesterday and not completed).
            'activeDiagnoses' => MedicalRecord::query()->where('status', MedicalRecord::STATUS_ONGOING),
        ]);

        return [
            'today' => $clinicToday,
            'tomorrow' => Carbon::parse($clinicToday)->addDay()->toDateString(),
            'totalPatients' => $counts['totalPatients'],
            'newPatientsThisMonth' => $counts['newPatientsThisMonth'],
            'upcomingAppointments' => $confirmed->count(),
            'appointmentsToday' => $confirmed->filter(fn (Appointment $appointment) => $appointment->app_date_time->toDateString() === $clinicToday)->count(),
            'operationsToday' => $today->count(),
            'ongoingToday' => $today->where('status', MedicalRecord::STATUS_ONGOING)->count(),
            'completedToday' => $today->where('status', MedicalRecord::STATUS_COMPLETED)->count(),
            // This vet's share of today's operations: today's visits they selected
            // (Selected, Ongoing or Completed). Counted by visit date, like operationsToday.
            'myOperationsToday' => $today->filter(fn (MedicalRecord $record) => (int) $record->veterinarian_id === $vetId)->count(),
            'activeDiagnoses' => $counts['activeDiagnoses'],
        ];
    }

    /**
     * Several counts in a single database round trip, instead of one query each.
     * A query without its own select is counted with COUNT(*); one with a select
     * (e.g. COUNT(DISTINCT pet_id)) is used as written.
     *
     * @param  array<string, Builder<covariant Model>|QueryBuilder>  $queries
     * @return array<string, int>
     */
    private function countsInOneQuery(array $queries): array
    {
        $select = DB::query();

        foreach ($queries as $name => $query) {
            $base = $query instanceof Builder ? $query->toBase() : $query;
            $select->selectSub($base->columns === null ? $base->selectRaw('COUNT(*)') : $base, $name);
        }

        $row = (array) $select->first();

        return array_map(fn ($count) => (int) $count, $row);
    }

    /**
     * Batch facts for one row of the Manage Medical Supplies table, from its loaded batches
     * (only those with items left and not disposed, next to be used first).
     *
     * @return array{usableBatches: int, nextExpiry: ?string, nextExpiryLabel: ?string, daysToNextExpiry: ?int, isExpiringSoon: bool, expiredQuantity: int}
     */
    private function supplyBatchFacts(MedicalSupply $supply): array
    {
        [$expired, $usable] = $supply->batches->partition(fn (MedicalSupplyBatch $batch) => $batch->isExpired());
        $next = $usable->first(fn (MedicalSupplyBatch $batch) => $batch->expires_on !== null);
        $days = $next?->daysUntilExpiry();

        return [
            'usableBatches' => $usable->count(),
            'nextExpiry' => $next?->expires_on->toDateString(),
            'nextExpiryLabel' => $next?->expires_on->format('M j, Y'),
            'daysToNextExpiry' => $days,
            'isExpiringSoon' => $days !== null && $days <= MedicalSupply::EXPIRING_SOON_DAYS,
            // Past their date and still on the shelf: not counted, waiting to be disposed of.
            'expiredQuantity' => (int) $expired->sum('quantity_left'),
        ];
    }

    /**
     * Choices for the vet's diagnosis form: active services (with the supplies each one
     * normally uses, to pre-fill) and active supplies with their current stock.
     *
     * @return array<string, mixed>
     */
    private function recordOptions(): array
    {
        $emergencyFee = Service::emergencyFee();

        return [
            // Shown as an automatic charge on emergencies; not in the services to tick.
            'emergencyFee' => $emergencyFee?->only(['id', 'name', 'price']),
            'services' => Service::query()
                ->where('is_active', true)
                ->when($emergencyFee, fn ($query) => $query->whereKeyNot($emergencyFee->id))
                ->with('supplies:id')
                ->orderBy('name')
                ->get()
                ->map(fn (Service $service) => [
                    'id' => $service->id,
                    'name' => $service->name,
                    'price' => $service->price,
                    'supplies' => $service->supplies->map(fn (MedicalSupply $supply) => [
                        'id' => $supply->id,
                        'quantity' => (int) $supply->pivot->quantity,
                    ])->values(),
                ]),
            // stock = usable stock only: expired batches can't be used on a patient.
            'supplies' => MedicalSupply::query()
                ->select(['id', 'name', 'category', 'unit_of_measure', 'unit_price'])
                ->withStock()
                ->where('is_active', true)
                ->orderBy('name')
                ->get()
                ->map(fn (MedicalSupply $supply) => [
                    'id' => $supply->id,
                    'name' => $supply->name,
                    'category' => $supply->category,
                    'unit' => $supply->unit_of_measure,
                    'stock' => $supply->stock_quantity,
                    'unitPrice' => $supply->unit_price,
                ]),
            'maxFileKb' => MedicalRecordController::MAX_FILE_KB,
        ];
    }

    /** @return array<string, mixed> */
    private function ownerProps(Request $request): array
    {
        // Sales Reports' period (and a custom range's dates) from the address. SalesReport::build
        // checks them and falls back to This month.
        $text = fn (string $key) => is_string($request->query($key)) ? $request->query($key) : null;
        [$period, $from, $to] = [$text('period') ?? SalesReport::DEFAULT_PERIOD, $text('from'), $text('to')];

        // Wrapped in fn (): switching the Sales Reports period reloads only salesReport,
        // without rebuilding every pet's records.
        return [
            // Home: today's picture of the clinic. Not deferred, because the owner lands on Home.
            // Home's 30-second refresh reloads only this prop.
            'ownerHome' => fn () => OwnerHome::build(),
            'petRecords' => fn () => $this->ownerPetRecords(),
            // Corrections to completed records waiting for (or already given) the owner's decision.
            'recordAmendments' => fn () => $this->recordAmendments(),
            // The heaviest props are deferred: the page shows first, then each of these loads in
            // its own parallel request (the owner lands on Home, which needs neither).
            'salesReport' => Inertia::defer(fn () => SalesReport::build($period, from: $from, to: $to), 'sales'),
            // Who processed payments, handled pets and reviewed bookings (Staff Activity page).
            'staffActivity' => Inertia::defer(fn () => StaffActivity::forOwner(), 'activity'),
        ];
    }

    /**
     * Every amendment request, pending ones first, then newest first: the clinic owner's
     * Record Amendments module (approval queue and audit history).
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function recordAmendments(): Collection
    {
        return MedicalRecordAmendment::query()
            ->with(['requester:id,name', 'reviewer:id,name', 'medicalRecord:id,pet_id,visit_date,service_type,status', 'medicalRecord.pet.owner:id,name'])
            ->orderByRaw('CASE WHEN status = ? THEN 0 ELSE 1 END', [MedicalRecordAmendment::STATUS_PENDING])
            ->latest()
            ->latest('id')
            ->get()
            ->map(function (MedicalRecordAmendment $amendment) {
                $record = $amendment->medicalRecord;

                return [
                    ...$this->amendmentFields($amendment),
                    'medicalRecordId' => $record->id,
                    'recordNumber' => $record->number(),
                    'visitAt' => $record->visit_date->format(self::CLINIC_TIME),
                    'type' => $record->service_type ?? 'Appointment',
                    'petId' => $record->pet_id,
                    'pet' => $record->pet?->petName ?? 'Unknown pet',
                    'species' => $record->pet?->species,
                    'breed' => $record->pet?->breed,
                    'photo' => $this->petPhotoUrl($record->pet),
                    'owner' => $record->pet?->ownerName(),
                ];
            })
            ->values();
    }

    /**
     * One amendment as staff see it (inside a record, and in the owner's module).
     *
     * @return array<string, mixed>
     */
    private function amendmentFields(MedicalRecordAmendment $amendment): array
    {
        return [
            'id' => $amendment->id,
            'field' => $amendment->field,
            'fieldLabel' => $amendment->fieldLabel(),
            'oldValue' => $amendment->old_value,
            'newValue' => $amendment->new_value,
            'reason' => $amendment->reason,
            'status' => $amendment->status,
            'requestedBy' => $amendment->requester?->name,
            'requestedById' => $amendment->requested_by,
            'requestedAt' => $amendment->created_at?->toIso8601String(),
            'reviewedBy' => $amendment->reviewer?->name,
            'reviewedAt' => $amendment->reviewed_at?->toIso8601String(),
            'reviewNote' => $amendment->review_note,
        ];
    }

    /**
     * Relations a medical record needs for recordVisit(). Vets and the clinic owner get every
     * amendment with who asked and who reviewed; pet owners only the approved ones they may
     * know about; clerks none.
     *
     * @return array<int|string, mixed>
     */
    private function recordRelations(bool $forPetOwner = false, bool $withAmendments = true): array
    {
        if (! $withAmendments) {
            return self::RECORD_RELATIONS;
        }

        return [
            ...self::RECORD_RELATIONS,
            ...($forPetOwner
                ? ['amendments' => fn ($query) => $query
                    ->where('status', MedicalRecordAmendment::STATUS_APPROVED)
                    ->whereNotIn('field', MedicalRecordAmendment::INTERNAL_FIELDS)
                    ->select(['id', 'medical_record_id', 'field', 'status', 'reviewed_at', 'created_at'])]
                : ['amendments.requester:id,name', 'amendments.reviewer:id,name']),
        ];
    }

    /** @return Collection<int, array<string, mixed>> */
    private function ownerPetRecords(): Collection
    {
        $pets = Pet::query()
            ->with([
                'owner:id,name,email,phone',
                'medicalRecords' => fn ($query) => $query
                    ->with($this->recordRelations())
                    ->orderByDesc('visit_date'),
            ])
            ->orderBy('petID')
            ->get();

        return $pets->map(fn (Pet $pet) => $this->petRecord($pet))->values();
    }

    /** @return array<string, mixed> */
    private function adminProps(): array
    {
        $roles = Role::query()->withCount('users')->orderBy('roleID')->get();
        $roleCounts = $roles->mapWithKeys(fn (Role $role) => [$role->roleName => (int) $role->users_count]);

        return [
            'adminStats' => [
                'totalUsers' => (int) $roleCounts->sum(),
                ...$this->countsInOneQuery([
                    'activeUsers' => User::query()->where('status', User::STATUS_ACTIVE),
                    'activeServices' => Service::query()->where('is_active', true),
                    'totalServices' => Service::query(),
                    'activeSupplies' => MedicalSupply::query()->where('is_active', true),
                    'totalSupplies' => MedicalSupply::query(),
                    'lowStockCount' => MedicalSupply::query()->lowStock(),
                ]),
            ],
            // Most urgent first (lowest stock). The card shows the full count; the panel lists up to 5.
            'lowStockSupplies' => MedicalSupply::query()
                ->select(['id', 'name', 'reorder_level', 'unit_of_measure'])
                ->withStock()
                ->lowStock()
                ->orderBy('stock_quantity')
                ->limit(5)
                ->get()
                ->map(fn (MedicalSupply $supply) => [
                    'id' => $supply->id,
                    'name' => $supply->name,
                    'stockQuantity' => $supply->stock_quantity,
                    'reorderLevel' => $supply->reorder_level,
                    'unitOfMeasure' => $supply->unit_of_measure,
                ]),
            // Full list for the Manage Services page: active first, then A-Z.
            // with() loads every service's supplies in ONE extra query, instead of one query per service.
            'services' => Service::query()
                ->with(['supplies' => fn ($query) => $query->orderBy('name')])
                ->orderByDesc('is_active')
                ->orderBy('name')
                ->get()
                ->map(fn (Service $service) => [
                    'id' => $service->id,
                    'name' => $service->name,
                    'description' => $service->description,
                    'price' => $service->price,
                    'isActive' => $service->is_active,
                    'showInBooking' => $service->show_in_booking,
                    // What it uses each time, e.g. 2 pcs of Absorbable Suture 3-0.
                    'supplies' => $service->supplies->map(fn (MedicalSupply $supply) => [
                        'id' => $supply->id,
                        'name' => $supply->name,
                        'unitOfMeasure' => $supply->unit_of_measure,
                        'quantity' => $supply->pivot->quantity,
                        'isActive' => $supply->is_active,
                    ]),
                ]),
            // Full list for the Manage Medical Supplies page: active first, then A-Z.
            // Stock is added by withStock(); the batches with items still on the shelf load in one extra query.
            'supplies' => MedicalSupply::query()
                ->withStock()
                ->withExists('batches as has_batches')
                ->with(['batches' => fn ($query) => $query->whereNull('disposed_at')->where('quantity_left', '>', 0)->firstToExpireFirst()])
                ->orderByDesc('is_active')
                ->orderBy('name')
                ->get()
                ->map(fn (MedicalSupply $supply) => [
                    'id' => $supply->id,
                    'name' => $supply->name,
                    'description' => $supply->description,
                    'category' => $supply->category,
                    'unitOfMeasure' => $supply->unit_of_measure,
                    'stockQuantity' => $supply->stock_quantity,
                    'reorderLevel' => $supply->reorder_level,
                    'unitPrice' => $supply->unit_price,
                    'isActive' => $supply->is_active,
                    'isLowStock' => $supply->isLowStock(),
                    // Unit can't change once there are batches (they're counted in it).
                    'hasBatches' => (bool) $supply->has_batches,
                    ...$this->supplyBatchFacts($supply),
                ]),
            // Dropdown choices come from the model, so the page and the server always match.
            'supplyOptions' => [
                'categories' => MedicalSupply::CATEGORIES,
                'units' => MedicalSupply::UNITS,
                'expiryRequiredCategories' => MedicalSupply::EXPIRY_REQUIRED_CATEGORIES,
                'expiringSoonDays' => MedicalSupply::EXPIRING_SOON_DAYS,
                'adjustReasons' => collect(SupplyStockMovement::REASONS)
                    ->map(fn (string $label, string $value) => ['value' => $value, 'label' => $label])
                    ->values(),
                // The clinic's date, for date pickers: no future "received" date, no past expiry.
                'today' => MedicalSupplyBatch::clinicToday()->toDateString(),
            ],
            'usersByRole' => $roleCounts
                ->filter()
                ->map(fn ($total, $role) => ['role' => $role, 'count' => $total])
                ->values(),
            'roles' => $roles->map(fn (Role $role) => [
                'id' => $role->roleID,
                'name' => $role->roleName,
                'label' => $role->label(),
                'permissions' => Role::PERMISSIONS[$role->roleName] ?? [],
                'userCount' => (int) $role->users_count,
            ])->values(),
            'managedUsers' => User::query()
                ->orderBy('name')
                ->get()
                ->map(fn (User $user) => [
                    'id' => $user->id,
                    'name' => $user->name,
                    ...RegistrationRules::splitName($user->name),
                    'username' => $user->username,
                    'email' => $user->email,
                    'phone' => $user->phone,
                    'address' => $user->address,
                    'role' => $user->role,
                    'status' => $user->status,
                    'photoUrl' => $user->profilePhotoUrl(),
                    'lastLoginAt' => $user->last_login_at?->toIso8601String(),
                    'createdAt' => $user->created_at?->toIso8601String(),
                ]),
            // Only what the screen shows: no emails, phones, or other personal details.
            'recentUsers' => User::query()
                ->latest()
                ->limit(5)
                ->get(['id', 'name', 'roleID', 'created_at'])
                ->map(fn (User $user) => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'role' => $user->role,
                    'createdAt' => $user->created_at?->toIso8601String(),
                ]),
        ];
    }

    /**
     * Every registered pet, with the status of its medical records:
     * Ongoing (a vet is working on one), Selected (a vet picked one), Upcoming (one not started yet),
     * Completed (all finished), or No Visits.
     *
     * @return array<string, mixed>
     */
    private function petRecord(Pet $pet): array
    {
        $records = $pet->medicalRecords;
        $lastVisit = $records->first(fn (MedicalRecord $record) => $record->visit_date->lessThanOrEqualTo(Appointment::clinicNow()));

        return [
            'id' => $pet->petID,
            'name' => $pet->petName,
            'species' => $pet->species,
            'breed' => $pet->breed,
            'sex' => $pet->sex,
            'dateOfBirth' => $pet->dateOfBirth?->toDateString(),
            'age' => $pet->dateOfBirth ? $pet->dateOfBirth->age : $pet->age,
            'weight' => $pet->weight,
            'photo' => $this->petPhotoUrl($pet),
            'owner' => [
                'name' => $pet->ownerName(),
                'email' => $pet->owner?->email,
                'phone' => $pet->ownerPhone(),
            ],
            'isWalkIn' => $pet->isUnlinkedWalkIn(),
            'status' => $this->petStatus($records),
            'lastVisitAt' => $lastVisit?->visit_date->format(self::CLINIC_TIME),
            'veterinarian' => $this->latestVeterinarian($records),
            'visits' => $records->map(fn (MedicalRecord $record) => $this->recordVisit($record))->values(),
        ];
    }

    /**
     * One status for a pet, from its records: Ongoing beats Selected beats Upcoming beats Completed.
     *
     * @param  Collection<int, MedicalRecord>  $records
     */
    private function petStatus(Collection $records): string
    {
        foreach ([MedicalRecord::STATUS_ONGOING, MedicalRecord::STATUS_SELECTED, MedicalRecord::STATUS_UPCOMING, MedicalRecord::STATUS_COMPLETED] as $status) {
            if ($records->contains('status', $status)) {
                return $status;
            }
        }

        return 'No Visits';
    }

    /**
     * The vet on the pet's most recent record that has one.
     *
     * @param  Collection<int, MedicalRecord>  $records  newest first
     */
    private function latestVeterinarian(Collection $records): ?string
    {
        return $records->first(fn (MedicalRecord $record) => $record->veterinarian !== null)?->veterinarian->name;
    }

    /**
     * Medical records grouped into one entry per pet, most recently seen pet first.
     *
     * @param  Builder<MedicalRecord>  $query
     * @param  bool  $forPetOwner  the pet's owner is viewing: leave out the clinic's internal notes
     * @param  bool  $withAmendments  false for clerks: no amendment history, badges or dates
     * @return Collection<int, array<string, mixed>>
     */
    private function medicalRecordsByPet(Builder $query, bool $forPetOwner = false, bool $withAmendments = true): Collection
    {
        return $query
            ->with(['pet.owner', 'appointment.user', ...$this->recordRelations($forPetOwner, $withAmendments)])
            ->orderByDesc('visit_date')
            ->get()
            ->groupBy('pet_id')
            ->map(fn (Collection $records) => $this->patientRecord($records, $forPetOwner, $withAmendments))
            ->sortByDesc('lastVisitAt')
            ->values();
    }

    /**
     * @param  Collection<int, MedicalRecord>  $records  one pet's records, newest first
     * @return array<string, mixed>
     */
    private function patientRecord(Collection $records, bool $forPetOwner = false, bool $withAmendments = true): array
    {
        /** @var MedicalRecord $latest */
        $latest = $records->first();
        $pet = $latest->pet;
        $appointment = $latest->appointment;
        $lastVisit = $records->first(fn (MedicalRecord $record) => $record->visit_date->lessThanOrEqualTo(Appointment::clinicNow())) ?? $records->last();

        return [
            'id' => $latest->pet_id,
            'name' => $pet?->petName ?? 'Unknown pet',
            'species' => $pet?->species,
            'breed' => $pet?->breed,
            'sex' => $pet?->sex,
            'dateOfBirth' => $pet?->dateOfBirth?->toDateString(),
            'age' => $pet?->dateOfBirth ? $pet->dateOfBirth->age : $pet?->age,
            'weight' => $pet?->weight,
            'photo' => $this->petPhotoUrl($pet),
            // The pet's owner (account or walk-in), falling back to whoever booked.
            'owner' => [
                'name' => $pet?->owner?->name ?? $pet?->walk_in_owner_name ?? $appointment?->ownerName() ?? 'Unknown owner',
                'email' => $pet?->owner?->email ?? $appointment?->ownerEmail(),
                'phone' => $pet?->ownerPhone() ?? $appointment?->ownerPhone(),
            ],
            'isWalkIn' => (bool) $pet?->isUnlinkedWalkIn(),
            'lastVisitAt' => $lastVisit->visit_date->format(self::CLINIC_TIME),
            'status' => $this->petStatus($records),
            'veterinarian' => $this->latestVeterinarian($records),
            'visits' => $records->map(fn (MedicalRecord $record) => $this->recordVisit($record, $forPetOwner, $withAmendments))->values(),
        ];
    }

    /**
     * One medical record as the record screens show it (vet, clerk, clinic owner, pet owner).
     *
     * @param  bool  $withAmendments  false for clerks: the amendments relation is not loaded
     * @return array<string, mixed>
     */
    private function recordVisit(MedicalRecord $record, bool $forPetOwner = false, bool $withAmendments = true): array
    {
        return [
            'id' => $record->id,
            'recordNumber' => $record->number(),
            'appointmentId' => $record->appointment_id,
            'startsAt' => $record->visit_date->format(self::CLINIC_TIME),
            'type' => $record->service_type ?? 'Appointment',
            'notes' => $record->chief_complaint,
            'diagnosis' => $record->diagnosis,
            'treatment' => $record->treatment,
            'suggestions' => $record->suggestions,
            'labResults' => $record->lab_results,
            // The clinic's internal notes: never sent to the pet's owner.
            ...($forPetOwner ? [] : ['vetNotes' => $record->vet_notes]),
            'recordStatus' => $record->status,
            'status' => $record->appointment?->status,
            'isEmergency' => (bool) $record->appointment?->is_emergency,
            'chargesEmergencyFee' => $record->chargesEmergencyFee(),
            // The linked booking, shown beside the vet's diagnosis form (clinic staff only).
            ...($forPetOwner || $record->appointment === null ? [] : ['appointment' => [
                'referenceNumber' => $record->appointment->reference_number,
                'bookedAt' => $record->appointment->created_at?->toIso8601String(),
                'representative' => trim($record->appointment->ar_first_name.' '.$record->appointment->ar_last_name) ?: null,
                'isWalkIn' => $record->appointment->isWalkInWithoutAccount(),
            ]]),
            'veterinarian' => $record->veterinarian?->name,
            'veterinarianId' => $record->veterinarian_id,
            'startedAt' => $record->started_at?->toIso8601String(),
            'completedAt' => $record->completed_at?->toIso8601String(),
            'createdBy' => $record->creator?->name,
            'createdAt' => $record->created_at?->toIso8601String(),
            'services' => $record->services->map(fn (Service $service) => [
                'id' => $service->id,
                'name' => $service->name,
                'price' => $service->pivot->price,
            ])->values(),
            'supplies' => $record->supplies->map(fn (MedicalSupply $supply) => [
                'id' => $supply->id,
                'name' => $supply->name,
                'unit' => $supply->unit_of_measure,
                'quantity' => (int) $supply->pivot->quantity,
            ])->values(),
            'files' => $record->files->map(fn (MedicalRecordFile $file) => [
                'id' => $file->id,
                'name' => $file->original_name,
                'url' => $file->url(),
                'isImage' => $file->isImage(),
                'size' => $file->size,
            ])->values(),
            // When the record was last corrected (pet owners: only fields they can see; clerks: never).
            ...($withAmendments ? [
                'amendedAt' => $record->amendments
                    ->where('status', MedicalRecordAmendment::STATUS_APPROVED)
                    ->max(fn (MedicalRecordAmendment $amendment) => $amendment->reviewed_at?->toIso8601String()),
            ] : []),
            // The full audit trail is for vets and the clinic owner only.
            ...($forPetOwner || ! $withAmendments ? [] : [
                'amendments' => $record->amendments->map(fn (MedicalRecordAmendment $amendment) => $this->amendmentFields($amendment))->values(),
            ]),
        ];
    }

    /**
     * The medical record behind a confirmed appointment, for the status column.
     *
     * @return array{medicalRecordId: int|null, visitStatus: string|null}
     */
    private function visitFields(Appointment $appointment): array
    {
        return [
            'medicalRecordId' => $appointment->medicalRecord?->id,
            'visitStatus' => $appointment->medicalRecord?->status,
        ];
    }

    /**
     * Emergency walk-in flags shared by the clerk and veterinarian appointment rows.
     *
     * @return array{isEmergency: bool, isWalkIn: bool}
     */
    private function emergencyFields(Appointment $appointment): array
    {
        return [
            'isEmergency' => $appointment->is_emergency,
            'isWalkIn' => $appointment->isWalkInWithoutAccount(),
        ];
    }

    private function petPhotoUrl(?Pet $pet): ?string
    {
        return $pet?->photoUrl();
    }
}
