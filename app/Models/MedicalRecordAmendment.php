<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * A requested correction to one text field of a Completed medical record.
 *
 * Pending → Approved (the new text is applied to the record) or Rejected (nothing changes).
 * The audit trail is append-only: once reviewed, a row can't change, and rows are never
 * deleted (the database also refuses to delete a medical record that has amendments).
 * Only the review fields can be filled in, once, while it is Pending.
 *
 * @property int $id
 * @property int $medical_record_id
 * @property string $field one of FIELDS
 * @property string|null $old_value the record's text when the amendment was requested
 * @property string|null $new_value
 * @property string $reason
 * @property string $status
 * @property int $requested_by
 * @property int|null $reviewed_by
 * @property string|null $review_note
 * @property Carbon|null $reviewed_at
 * @property Carbon $created_at
 */
class MedicalRecordAmendment extends Model
{
    public const STATUS_PENDING = 'Pending';

    public const STATUS_APPROVED = 'Approved';

    public const STATUS_REJECTED = 'Rejected';

    /**
     * Clinical text that can be corrected, with its label. Services, supplies and files are
     * not: they drive the bill and stock, which are corrected through billing instead.
     */
    public const FIELDS = [
        'diagnosis' => 'Diagnosis',
        'treatment' => 'Treatment',
        'suggestions' => 'Home care & suggestions',
        'lab_results' => 'Lab results',
        'vet_notes' => 'Vet notes',
    ];

    /** Clinic-only fields: their amendments are never shown to pet owners. */
    public const INTERNAL_FIELDS = ['vet_notes'];

    /** The only columns a review may fill in. */
    private const REVIEW_COLUMNS = ['status', 'reviewed_by', 'review_note', 'reviewed_at', 'updated_at'];

    protected $fillable = [
        'medical_record_id',
        'field',
        'old_value',
        'new_value',
        'reason',
        'status',
        'requested_by',
        'reviewed_by',
        'review_note',
        'reviewed_at',
    ];

    protected $attributes = [
        'status' => self::STATUS_PENDING,
    ];

    protected static function booted(): void
    {
        static::updating(function (self $amendment): void {
            if ($amendment->getOriginal('status') !== self::STATUS_PENDING) {
                throw new LogicException('A reviewed amendment cannot be changed.');
            }

            $changed = array_diff(array_keys($amendment->getDirty()), self::REVIEW_COLUMNS);
            if ($changed !== []) {
                throw new LogicException('Only the review of an amendment can be recorded: '.implode(', ', $changed).' cannot change.');
            }
        });

        static::deleting(function (): void {
            throw new LogicException('Medical record amendments are part of the audit trail and cannot be deleted.');
        });
    }

    protected function casts(): array
    {
        return [
            'reviewed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<MedicalRecord, $this> */
    public function medicalRecord(): BelongsTo
    {
        return $this->belongsTo(MedicalRecord::class);
    }

    /** @return BelongsTo<User, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function fieldLabel(): string
    {
        return self::FIELDS[$this->field] ?? $this->field;
    }

    /** Pet owners may see that this field was corrected (never vet notes). */
    public function isVisibleToPetOwner(): bool
    {
        return ! in_array($this->field, self::INTERNAL_FIELDS, true);
    }
}
