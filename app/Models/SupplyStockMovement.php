<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * One line of a supply's stock history: which batch changed, by how much, why and by whom.
 * History is only ever added to: a mistake is fixed with a new adjustment, never by editing.
 */
class SupplyStockMovement extends Model
{
    protected $table = 'medical_supply_stock_movements';

    /** There is no updated_at: a history line never changes. */
    public const UPDATED_AT = null;

    /** The stock count from before batches existed (made by the migration). */
    public const TYPE_OPENING = 'opening';

    public const TYPE_RECEIVED = 'received';

    /** Taken for a medical record (negative). */
    public const TYPE_USED = 'used';

    /** Given back when a vet lowers or removes a supply on a record (positive). */
    public const TYPE_RETURNED = 'returned';

    public const TYPE_ADJUSTED = 'adjusted';

    public const TYPE_DISPOSED = 'disposed';

    /** Lot number, dates or notes changed; the amount doesn't (0). */
    public const TYPE_EDITED = 'edited';

    /** Why the admin adjusted a batch, with the label shown in the form and the history. */
    public const REASONS = [
        'damaged' => 'Damaged or broken',
        'lost' => 'Lost or missing',
        'count_correction' => 'Count correction',
        'returned_to_supplier' => 'Returned to supplier',
    ];

    protected $fillable = [
        'medical_supply_id',
        'medical_supply_batch_id',
        'type',
        'quantity_change',
        'reason',
        'note',
        'medical_record_id',
        'user_id',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'quantity_change' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Stock history lines cannot be changed.'));
        static::deleting(fn () => throw new LogicException('Stock history lines cannot be deleted.'));
    }

    /** @return BelongsTo<MedicalSupplyBatch, $this> */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(MedicalSupplyBatch::class, 'medical_supply_batch_id');
    }

    /** @return BelongsTo<User, $this> null: done by the system (e.g. the migration) */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<MedicalRecord, $this> */
    public function medicalRecord(): BelongsTo
    {
        return $this->belongsTo(MedicalRecord::class);
    }
}
