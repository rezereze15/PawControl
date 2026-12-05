<?php

namespace App\Http\Controllers;

use App\Models\MedicalRecord;
use App\Models\MedicalRecordAmendment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Corrections to Completed (locked) medical records: the vet who completed a record
 * requests one, with a reason; the clinic owner approves or rejects it. Approval writes
 * the new text to the record; the amendment keeps the old text, so nothing is lost.
 */
class MedicalRecordAmendmentController extends Controller
{
    /** Veterinarian: ask to correct one clinical text field of a record they completed. */
    public function store(Request $request, MedicalRecord $medicalRecord): RedirectResponse
    {
        $vetId = (int) $request->user()->getAuthIdentifier();
        $this->ensureCanRequest($medicalRecord, $vetId);

        $request->merge([
            'new_value' => trim((string) $request->input('new_value')) ?: null,
            'reason' => trim((string) $request->input('reason')),
        ]);
        $validated = $request->validate([
            'field' => ['required', 'string', Rule::in(array_keys(MedicalRecordAmendment::FIELDS))],
            // A completed record always has a diagnosis, so it can be corrected but not removed.
            'new_value' => ['nullable', 'required_if:field,diagnosis', 'string', 'max:5000'],
            'reason' => ['required', 'string', 'min:10', 'max:1000'],
        ], [
            'new_value.required_if' => 'The diagnosis can be corrected, but not left empty.',
            'reason.required' => 'Explain why this correction is needed.',
            'reason.min' => 'Explain why this correction is needed (at least 10 characters).',
        ], [
            'new_value' => 'corrected text',
        ]);

        DB::transaction(function () use ($medicalRecord, $validated, $vetId): void {
            // Locked so two requests for the same field can't both get in.
            $record = MedicalRecord::query()->lockForUpdate()->findOrFail($medicalRecord->id);
            $this->ensureCanRequest($record, $vetId);
            $field = $validated['field'];

            if ($record->{$field} === $validated['new_value']) {
                throw ValidationException::withMessages(['new_value' => 'This is the same as the current text. Change it before sending.']);
            }

            if ($record->amendments()->where('field', $field)->where('status', MedicalRecordAmendment::STATUS_PENDING)->exists()) {
                throw ValidationException::withMessages(['field' => 'This field already has a correction waiting for the clinic owner.']);
            }

            $record->amendments()->create([
                'field' => $field,
                'old_value' => $record->{$field},
                'new_value' => $validated['new_value'],
                'reason' => $validated['reason'],
                'requested_by' => $vetId,
            ]);
        });

        return back()->with('success', 'Amendment request sent to the clinic owner for approval.');
    }

    /** Clinic owner: apply the correction to the record. */
    public function approve(Request $request, MedicalRecordAmendment $amendment): RedirectResponse
    {
        $validated = $request->validate(['review_note' => ['nullable', 'string', 'max:1000']]);

        $this->review($request, $amendment, function (MedicalRecordAmendment $pending, MedicalRecord $record): void {
            // The text the vet corrected must still be the record's text: otherwise another
            // amendment changed it meanwhile, and this one would silently undo it.
            if ($record->{$pending->field} !== $pending->old_value) {
                throw ValidationException::withMessages([
                    'amendment' => 'The record has changed since this request was made. Reject it and ask the vet for a new one.',
                ]);
            }

            $record->applyAmendment($pending);
        }, MedicalRecordAmendment::STATUS_APPROVED, trim((string) ($validated['review_note'] ?? '')) ?: null);

        return back()->with('success', 'Amendment approved. The medical record has been corrected.');
    }

    /** Clinic owner: refuse the correction; the record stays as it is. */
    public function reject(Request $request, MedicalRecordAmendment $amendment): RedirectResponse
    {
        $request->merge(['review_note' => trim((string) $request->input('review_note'))]);
        $validated = $request->validate(
            ['review_note' => ['required', 'string', 'min:5', 'max:1000']],
            [
                'review_note.required' => 'Tell the vet why the correction is rejected.',
                'review_note.min' => 'Tell the vet why the correction is rejected (at least 5 characters).',
            ],
        );

        $this->review($request, $amendment, fn () => null, MedicalRecordAmendment::STATUS_REJECTED, $validated['review_note']);

        return back()->with('success', 'Amendment rejected. The medical record was not changed.');
    }

    /**
     * Record the clinic owner's decision once, under row locks: a request can't be reviewed
     * twice (e.g. two tabs), and no one reviews their own request.
     *
     * @param  callable(MedicalRecordAmendment, MedicalRecord): void  $apply
     */
    private function review(Request $request, MedicalRecordAmendment $amendment, callable $apply, string $status, ?string $note): void
    {
        $reviewerId = (int) $request->user()->getAuthIdentifier();

        // Separation of duties: the person who asked for a change never approves it.
        abort_if($amendment->requested_by === $reviewerId, 403, 'You cannot review your own amendment request.');

        DB::transaction(function () use ($amendment, $apply, $status, $note, $reviewerId): void {
            $pending = MedicalRecordAmendment::query()->lockForUpdate()->findOrFail($amendment->id);

            if (! $pending->isPending()) {
                throw ValidationException::withMessages(['amendment' => 'This request was already '.strtolower($pending->status).'.']);
            }

            $record = MedicalRecord::query()->lockForUpdate()->findOrFail($pending->medical_record_id);
            $apply($pending, $record);

            $pending->update([
                'status' => $status,
                'reviewed_by' => $reviewerId,
                'review_note' => $note,
                'reviewed_at' => now(),
            ]);
        });
    }

    /** Only Completed records are amended (others are edited directly), and only by the vet who handled them. */
    private function ensureCanRequest(MedicalRecord $record, int $vetId): void
    {
        if (! $record->isCompleted()) {
            throw ValidationException::withMessages(['amendment' => 'Only completed records need an amendment. Edit this record directly.']);
        }

        abort_unless((int) $record->veterinarian_id === $vetId, 403, 'Only the veterinarian who completed this record can request an amendment.');
    }
}
