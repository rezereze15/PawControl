<?php

namespace Tests\Feature;

use App\Exceptions\MedicalRecordLockedException;
use App\Models\Appointment;
use App\Models\MedicalRecord;
use App\Models\MedicalRecordAmendment;
use App\Models\Pet;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use LogicException;
use Tests\TestCase;

/**
 * Completed records stay locked. A correction is requested by the vet who completed the
 * record, with a reason, and applied only when the clinic owner approves it. The old text
 * is kept, and the audit trail itself can't be edited or deleted.
 */
class MedicalRecordAmendmentTest extends TestCase
{
    private int $reference = 7000;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-05 09:00:00');
    }

    public function test_the_vet_requests_a_correction_and_the_owner_approves_it(): void
    {
        $vet = $this->user('veterinarian', 'Ana Cruz');
        $owner = $this->user('owner', 'Clinic Owner');
        $record = $this->completedRecord($vet);

        $this->actingAs($vet)
            ->post(route('medical-records.amendments.store', $record), [
                'field' => 'treatment',
                'new_value' => '  Amoxicillin 5 mg twice a day  ',
                'reason' => 'Wrong dosage: entered 50 mg, should be 5 mg.',
            ])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $amendment = MedicalRecordAmendment::query()->sole();
        $this->assertSame(MedicalRecordAmendment::STATUS_PENDING, $amendment->status);
        $this->assertSame('Amoxicillin 50 mg twice a day', $amendment->old_value);
        $this->assertSame('Amoxicillin 5 mg twice a day', $amendment->new_value);
        $this->assertSame($vet->id, $amendment->requested_by);
        // Nothing changes until the owner approves.
        $this->assertSame('Amoxicillin 50 mg twice a day', $record->fresh()->treatment);

        $this->actingAs($owner)
            ->post(route('record-amendments.approve', $amendment))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $record->refresh();
        $amendment->refresh();
        $this->assertSame('Amoxicillin 5 mg twice a day', $record->treatment);
        $this->assertSame(MedicalRecord::STATUS_COMPLETED, $record->status);
        $this->assertSame(MedicalRecordAmendment::STATUS_APPROVED, $amendment->status);
        $this->assertSame($owner->id, $amendment->reviewed_by);
        $this->assertNotNull($amendment->reviewed_at);
        // The original text is still on file.
        $this->assertSame('Amoxicillin 50 mg twice a day', $amendment->old_value);
    }

    public function test_rejecting_needs_a_note_and_leaves_the_record_as_it_was(): void
    {
        $vet = $this->user('veterinarian');
        $owner = $this->user('owner');
        $record = $this->completedRecord($vet);
        $amendment = $this->request($vet, $record, 'diagnosis', 'Otitis externa, both ears');

        $this->actingAs($owner)
            ->post(route('record-amendments.reject', $amendment), ['review_note' => ' '])
            ->assertSessionHasErrors('review_note');
        $this->assertTrue($amendment->fresh()->isPending());

        $this->actingAs($owner)
            ->post(route('record-amendments.reject', $amendment), ['review_note' => 'The exam notes say left ear only.'])
            ->assertSessionHasNoErrors();

        $amendment->refresh();
        $this->assertSame(MedicalRecordAmendment::STATUS_REJECTED, $amendment->status);
        $this->assertSame('The exam notes say left ear only.', $amendment->review_note);
        $this->assertSame('Otitis externa, left ear', $record->fresh()->diagnosis);
    }

    public function test_only_the_vet_who_completed_the_record_can_request_and_only_once_it_is_completed(): void
    {
        $ana = $this->user('veterinarian');
        $ben = $this->user('veterinarian');
        $record = $this->completedRecord($ana);
        $payload = ['field' => 'treatment', 'new_value' => 'Something else', 'reason' => 'A long enough reason.'];

        $this->actingAs($ben)->post(route('medical-records.amendments.store', $record), $payload)->assertForbidden();

        foreach (['clerk', 'owner', 'customer'] as $role) {
            $this->actingAs($this->user($role))->post(route('medical-records.amendments.store', $record), $payload)->assertForbidden();
        }

        // A record still in progress is edited directly, not amended.
        $ongoing = $this->completedRecord($ana, status: MedicalRecord::STATUS_ONGOING);
        $this->actingAs($ana)->post(route('medical-records.amendments.store', $ongoing), $payload)->assertSessionHasErrors('amendment');

        $this->assertSame(0, MedicalRecordAmendment::query()->count());
    }

    public function test_a_request_needs_a_reason_a_real_change_and_one_pending_request_per_field(): void
    {
        $vet = $this->user('veterinarian');
        $record = $this->completedRecord($vet);
        $send = fn (array $data) => $this->actingAs($vet)->post(route('medical-records.amendments.store', $record), [
            'field' => 'treatment', 'new_value' => 'Amoxicillin 5 mg', 'reason' => 'Wrong dosage was entered.', ...$data,
        ]);

        $send(['reason' => 'typo'])->assertSessionHasErrors('reason');
        $send(['reason' => ''])->assertSessionHasErrors('reason');
        $send(['new_value' => 'Amoxicillin 50 mg twice a day'])->assertSessionHasErrors('new_value');
        // Billing and workflow columns are never amendable.
        $send(['field' => 'status', 'new_value' => 'Ongoing'])->assertSessionHasErrors('field');
        $send(['field' => 'service_type'])->assertSessionHasErrors('field');
        // A completed record keeps a diagnosis.
        $send(['field' => 'diagnosis', 'new_value' => ''])->assertSessionHasErrors('new_value');
        $this->assertSame(0, MedicalRecordAmendment::query()->count());

        $send([])->assertSessionHasNoErrors();
        $send(['new_value' => 'Amoxicillin 10 mg'])->assertSessionHasErrors('field');
        // Another field can still be corrected meanwhile, and an empty field can be filled in.
        $send(['field' => 'lab_results', 'new_value' => 'CBC normal'])->assertSessionHasNoErrors();

        $this->assertSame(2, MedicalRecordAmendment::query()->count());
    }

    public function test_only_the_clinic_owner_reviews_and_a_request_is_reviewed_once(): void
    {
        $vet = $this->user('veterinarian');
        $owner = $this->user('owner');
        $record = $this->completedRecord($vet);
        $amendment = $this->request($vet, $record, 'treatment', 'Amoxicillin 5 mg');

        foreach (['veterinarian', 'clerk', 'admin', 'customer'] as $role) {
            $this->actingAs($this->user($role))->post(route('record-amendments.approve', $amendment))->assertForbidden();
        }
        // Not even the vet who asked for it.
        $this->actingAs($vet)->post(route('record-amendments.approve', $amendment))->assertForbidden();
        $this->assertTrue($amendment->fresh()->isPending());

        $this->actingAs($owner)->post(route('record-amendments.approve', $amendment))->assertSessionHasNoErrors();
        $this->actingAs($owner)->post(route('record-amendments.reject', $amendment), ['review_note' => 'Changed my mind.'])
            ->assertSessionHasErrors('amendment');
        $this->actingAs($owner)->post(route('record-amendments.approve', $amendment))->assertSessionHasErrors('amendment');

        $this->assertSame(MedicalRecordAmendment::STATUS_APPROVED, $amendment->fresh()->status);
    }

    public function test_an_outdated_request_never_overwrites_a_newer_correction(): void
    {
        $vet = $this->user('veterinarian');
        $owner = $this->user('owner');
        $record = $this->completedRecord($vet);
        // Made against text the record no longer has.
        $stale = $record->amendments()->create([
            'field' => 'treatment', 'old_value' => 'Some older text', 'new_value' => 'Stale correction',
            'reason' => 'Requested before another change.', 'requested_by' => $vet->id,
        ]);

        $this->actingAs($owner)->post(route('record-amendments.approve', $stale))->assertSessionHasErrors('amendment');

        $this->assertSame('Amoxicillin 50 mg twice a day', $record->fresh()->treatment);
        $this->assertTrue($stale->fresh()->isPending());
    }

    public function test_the_audit_trail_and_the_record_stay_tamper_proof(): void
    {
        $vet = $this->user('veterinarian');
        $owner = $this->user('owner');
        $record = $this->completedRecord($vet);
        $amendment = $this->request($vet, $record, 'treatment', 'Amoxicillin 5 mg');

        // A pending request's content can't be swapped before review.
        try {
            $amendment->update(['new_value' => 'Something the vet never asked for']);
            $this->fail('A pending amendment\'s text was changed.');
        } catch (LogicException) {
        }

        $this->actingAs($owner)->post(route('record-amendments.approve', $amendment));
        $amendment->refresh();

        foreach ([fn () => $amendment->update(['status' => MedicalRecordAmendment::STATUS_PENDING]), fn () => $amendment->delete()] as $tamper) {
            try {
                $tamper();
                $this->fail('A reviewed amendment was changed or deleted.');
            } catch (LogicException) {
            }
        }

        // Deleting the record in the database (around the models) can't take the trail with it.
        try {
            DB::table('medical_records')->where('id', $record->id)->delete();
            $this->fail('A medical record with amendments was deleted.');
        } catch (QueryException) {
        }
        $this->assertDatabaseHas('medical_record_amendments', ['id' => $amendment->id]);

        // The record itself is still locked for every other kind of change.
        $this->expectException(MedicalRecordLockedException::class);
        $record->fresh()->update(['diagnosis' => 'Edited around the workflow']);
    }

    public function test_dashboards_show_the_amendments_to_staff_and_only_the_correction_date_to_pet_owners(): void
    {
        $vet = $this->user('veterinarian', 'Ana Cruz');
        $owner = $this->user('owner');
        $record = $this->completedRecord($vet);
        $petOwner = User::query()->findOrFail($record->pet->petOwnerID);

        $notes = $this->request($vet, $record, 'vet_notes', 'Internal: owner was late.');
        $this->actingAs($owner)->post(route('record-amendments.approve', $notes));
        $pending = $this->request($vet, $record, 'treatment', 'Amoxicillin 5 mg');

        $this->actingAs($owner)->get(route('dashboard.role', 'owner'))->assertInertia(fn (Assert $page) => $page
            ->has('recordAmendments', 2)
            // Pending first: the owner's queue.
            ->where('recordAmendments.0.id', $pending->id)
            ->where('recordAmendments.0.status', 'Pending')
            ->where('recordAmendments.0.fieldLabel', 'Treatment')
            ->where('recordAmendments.0.oldValue', 'Amoxicillin 50 mg twice a day')
            ->where('recordAmendments.0.requestedBy', 'Ana Cruz')
            ->where('recordAmendments.0.recordNumber', $record->number())
            ->where('recordAmendments.1.status', 'Approved'));

        $this->actingAs($vet)->get(route('dashboard.role', 'veterinarian'))->assertInertia(fn (Assert $page) => $page
            ->has('patientRecords.0.visits.0.amendments', 2)
            ->where('patientRecords.0.visits.0.amendments.1.status', 'Pending')
            ->whereNot('patientRecords.0.visits.0.amendedAt', null));

        // Corrections are between the vets and the clinic owner: clerks see none of them.
        $this->actingAs($this->user('clerk'))->get(route('dashboard.role', 'clerk'))->assertInertia(fn (Assert $page) => $page
            ->has('patientRecords.0.visits.0')
            ->where('patientRecords.0.visits.0.treatment', 'Amoxicillin 50 mg twice a day')
            ->missing('patientRecords.0.visits.0.amendments')
            ->missing('patientRecords.0.visits.0.amendedAt'));

        // Only vet notes were corrected so far: nothing the pet owner can see.
        $this->actingAs($petOwner)->get(route('dashboard.role', 'customer'))->assertInertia(fn (Assert $page) => $page
            ->missing('medicalRecords.0.visits.0.amendments')
            ->missing('medicalRecords.0.visits.0.vetNotes')
            ->where('medicalRecords.0.visits.0.amendedAt', null));

        $this->actingAs($owner)->post(route('record-amendments.approve', $pending));

        $this->actingAs($petOwner)->get(route('dashboard.role', 'customer'))->assertInertia(fn (Assert $page) => $page
            ->where('medicalRecords.0.visits.0.treatment', 'Amoxicillin 5 mg')
            ->whereNot('medicalRecords.0.visits.0.amendedAt', null)
            ->missing('medicalRecords.0.visits.0.amendments'));
    }

    private function request(User $vet, MedicalRecord $record, string $field, ?string $newValue): MedicalRecordAmendment
    {
        $this->actingAs($vet)
            ->post(route('medical-records.amendments.store', $record), [
                'field' => $field, 'new_value' => $newValue, 'reason' => 'Correcting what was entered.',
            ])
            ->assertSessionHasNoErrors();

        return MedicalRecordAmendment::query()->latest('id')->firstOrFail();
    }

    private function completedRecord(User $vet, string $status = MedicalRecord::STATUS_COMPLETED): MedicalRecord
    {
        $petOwner = $this->user('customer');
        $pet = Pet::create(['petName' => 'Bantay', 'species' => 'Dog', 'breed' => 'Aspin', 'age' => 3, 'petOwnerID' => $petOwner->id]);
        $appointment = Appointment::create([
            'ar_first_name' => 'Juana', 'ar_last_name' => 'Reyes', 'pet_id' => $pet->petID, 'service_type' => 'Consultation',
            'app_date_time' => now()->subDay(), 'reference_number' => (string) $this->reference++,
            'status' => Appointment::STATUS_CONFIRMED, 'user_id' => $petOwner->id,
        ]);

        $record = MedicalRecord::forAcceptedAppointment($appointment, null);
        $record->forceFill([
            'status' => $status,
            'veterinarian_id' => $vet->id,
            'diagnosis' => 'Otitis externa, left ear',
            'treatment' => 'Amoxicillin 50 mg twice a day',
            'vet_notes' => 'Calm patient.',
            'started_at' => now()->subDay(),
            'completed_at' => $status === MedicalRecord::STATUS_COMPLETED ? now()->subDay() : null,
        ])->save();

        return $record;
    }

    private function user(string $role, ?string $name = null): User
    {
        return User::factory()->create(['role' => $role, 'status' => 'Active', ...($name ? ['name' => $name] : [])]);
    }
}
