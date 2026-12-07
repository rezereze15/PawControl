<?php

namespace App\Support;

use App\Models\Appointment;
use App\Models\Billing;
use App\Models\BillingItem;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * The pet owner's Payment History: every payment for the pets they own, newest first.
 *
 * Read-only: everything here is already recorded, as two kinds of rows:
 *  - "downPayment": the ₱200 paid online when booking (appointments table)
 *  - "bill":        the clinic bill made when the vet completes a visit (billings table),
 *                   shown in the clerk's receipt popup, read-only
 *
 * "Mine" means the pet belongs to the user (pets.petOwnerID), the same rule as the
 * Pet Medical Records tab, so emergency walk-ins the clerk created for their pet count too.
 */
final class PaymentHistory
{
    /** Status labels for a down payment, from its appointment's status. */
    private const DOWN_PAYMENT_STATUS = [
        Appointment::STATUS_PENDING => 'Pending verification',
        Appointment::STATUS_CONFIRMED => 'Paid',
        Appointment::STATUS_REJECTED => 'Rejected',
        Appointment::STATUS_CANCELLED => 'Cancelled',
    ];

    /** @return list<array<string, mixed>> */
    public static function forOwner(User $user): array
    {
        $ownsPet = fn (Builder $pet) => $pet->where('petOwnerID', $user->getAuthIdentifier());

        return collect()
            ->concat(self::downPayments($ownsPet))
            ->concat(self::bills($ownsPet))
            // Newest first; "sortKey" is a sortable clinic-time string.
            ->sortByDesc('sortKey')
            ->values()
            ->all();
    }

    /** The ₱200 booking down payments (emergency walk-ins pay none). */
    private static function downPayments(\Closure $ownsPet): array
    {
        return Appointment::query()
            ->with('pet')
            ->whereHas('pet', $ownsPet)
            ->where('is_emergency', false)
            ->get()
            ->map(fn (Appointment $appointment) => [
                'id' => 'down-payment-'.$appointment->id,
                'kind' => 'downPayment',
                'pet' => $appointment->pet?->petName ?? 'Unknown pet',
                'description' => 'Down payment',
                'service' => $appointment->service_type ?? 'Appointment',
                'method' => Appointment::PAYMENT_METHODS[$appointment->payment_method] ?? null,
                'reference' => $appointment->reference_number,
                'amount' => (float) Appointment::DOWN_PAYMENT,
                'status' => self::DOWN_PAYMENT_STATUS[$appointment->status] ?? $appointment->status,
                'rejectionReason' => $appointment->rejection_reason,
                // created_at is the real moment they booked: shown on the clinic's clock.
                ...self::moment($appointment->created_at->copy()->timezone(config('app.clinic_timezone'))),
                // app_date_time is already the clinic's clock time.
                'visitDate' => $appointment->app_date_time->format('F j, Y, g:i A'),
                'proofUrl' => $appointment->proofUrl(),
                'proofIsPdf' => $appointment->proofIsPdf(),
            ])
            ->all();
    }

    /**
     * Clinic bills. `receipt` has the same shape as the clerk's Billings list
     * (DashboardController::upcomingBillings), so the clerk's BillingReceiptModal can show
     * it read-only; the amount is the receipt total (BillingReceipt::data).
     */
    private static function bills(\Closure $ownsPet): array
    {
        return Billing::query()
            ->with(['items', 'veterinarian:id,name', 'payer:id,name', 'medicalRecord.pet', 'medicalRecord.appointment.user', 'medicalRecord.appointment.pet'])
            ->whereHas('medicalRecord.pet', $ownsPet)
            ->get()
            ->map(function (Billing $billing) {
                $record = $billing->medicalRecord;
                $appointment = $record->appointment;
                // Paid bills are dated when paid; unpaid ones when the bill was issued.
                $when = ($billing->paid_at ?? $billing->issued_at)->copy()->timezone(config('app.clinic_timezone'));

                return [
                    'id' => 'bill-'.$billing->id,
                    'kind' => 'bill',
                    'pet' => $record->pet?->petName ?? 'Unknown pet',
                    'description' => 'Clinic bill',
                    'service' => $record->service_type ?? 'Appointment',
                    'method' => null,
                    'reference' => $billing->reference_number,
                    'amount' => (float) BillingReceipt::data($billing)['total'],
                    'status' => $billing->status,
                    'rejectionReason' => null,
                    ...self::moment($when),
                    'visitDate' => $record->visit_date->format('F j, Y'),
                    'receipt' => [
                        'id' => $billing->id,
                        'receiptNo' => $billing->receiptNumber(),
                        'dateIssued' => $billing->issued_at->toDateString(),
                        'owner' => $appointment?->ownerName() ?? $record->pet?->ownerName() ?? 'Unknown owner',
                        'email' => $appointment?->ownerEmail() ?? '',
                        'phone' => $appointment?->ownerPhone() ?? '',
                        'pet' => $record->pet?->petName ?? 'Unknown pet',
                        'petId' => $record->pet_id,
                        'species' => $record->pet?->species,
                        'breed' => $record->pet?->breed,
                        'veterinarian' => $billing->veterinarian?->name,
                        'status' => $billing->status,
                        'items' => $billing->items->map(fn (BillingItem $item) => [
                            'id' => $item->id,
                            'description' => $item->description,
                            'qty' => $item->quantity,
                            'unitPrice' => (float) $item->unit_price,
                        ])->values()->all(),
                        'discount' => (float) $billing->discount,
                        'downPayment' => (float) $billing->down_payment,
                        'notes' => $billing->notes ?? '',
                        'referenceNumber' => $billing->reference_number ?? '',
                        'paidAt' => $billing->paid_at?->toDateString(),
                        'paidBy' => $billing->payer?->name,
                    ],
                ];
            })
            ->all();
    }

    /** @return array{day: string, when: string, sortKey: string} */
    private static function moment(CarbonInterface $time): array
    {
        return [
            'day' => $time->format('Y-m-d'),
            'when' => $time->format('M j, Y, g:i A'),
            'sortKey' => $time->format('Y-m-d H:i:s'),
        ];
    }
}
