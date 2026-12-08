<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One delivery of a medical supply: how many came in, how many are left, and when they expire.
 * Only App\Support\SupplyStock changes the amounts, and it writes each change to the stock history.
 *
 * @property int $id
 * @property int $medical_supply_id
 * @property string|null $lot_number from the supplier's label
 * @property int $quantity_received
 * @property int $quantity_left
 * @property CarbonImmutable|null $expires_on null: doesn't expire, or not known (opening stock)
 * @property CarbonImmutable $received_on
 * @property string|null $notes
 * @property bool $is_opening_stock the stock count from before batches existed
 * @property CarbonImmutable|null $disposed_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class MedicalSupplyBatch extends Model
{
    public const STATUS_USABLE = 'usable';

    public const STATUS_EXPIRED = 'expired';

    public const STATUS_USED_UP = 'used_up';

    public const STATUS_DISPOSED = 'disposed';

    protected $fillable = [
        'medical_supply_id',
        'lot_number',
        'quantity_received',
        'quantity_left',
        'expires_on',
        'received_on',
        'notes',
        'is_opening_stock',
        'disposed_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'quantity_received' => 'integer',
            'quantity_left' => 'integer',
            'expires_on' => 'immutable_date',
            'received_on' => 'immutable_date',
            'is_opening_stock' => 'boolean',
            'disposed_at' => 'immutable_datetime',
        ];
    }

    /** Today at the clinic (Asia/Manila), not on the server (UTC). A batch can still be used on its expiration date. */
    public static function clinicToday(): CarbonImmutable
    {
        return CarbonImmutable::now(config('app.clinic_timezone', 'Asia/Manila'))->startOfDay();
    }

    /**
     * Batches whose items count as stock: not disposed, something left, and not past the expiration date.
     *
     * @param  Builder<MedicalSupplyBatch>  $query
     */
    #[Scope]
    protected function usable(Builder $query): void
    {
        $query->whereNull('disposed_at')
            ->where('quantity_left', '>', 0)
            ->where(fn (Builder $query) => $query->whereNull('expires_on')
                ->orWhere('expires_on', '>=', self::clinicToday()->toDateString()));
    }

    /**
     * Past their expiration date with items still on the shelf: waiting to be disposed of.
     *
     * @param  Builder<MedicalSupplyBatch>  $query
     */
    #[Scope]
    protected function expired(Builder $query): void
    {
        $query->whereNull('disposed_at')
            ->where('quantity_left', '>', 0)
            ->where('expires_on', '<', self::clinicToday()->toDateString());
    }

    /**
     * First Expired, First Out: the batch that expires first, then ones with no date, oldest delivery first.
     *
     * @param  Builder<MedicalSupplyBatch>  $query
     */
    #[Scope]
    protected function firstToExpireFirst(Builder $query): void
    {
        $query->orderByRaw('CASE WHEN expires_on IS NULL THEN 1 ELSE 0 END')
            ->orderBy('expires_on')
            ->orderBy('received_on')
            ->orderBy('id');
    }

    public function isExpired(): bool
    {
        return $this->expires_on !== null
            && $this->expires_on->toDateString() < self::clinicToday()->toDateString();
    }

    public function status(): string
    {
        return match (true) {
            $this->disposed_at !== null => self::STATUS_DISPOSED,
            $this->quantity_left <= 0 => self::STATUS_USED_UP,
            $this->isExpired() => self::STATUS_EXPIRED,
            default => self::STATUS_USABLE,
        };
    }

    /** Days until the expiration date (0 = today, negative = already expired), or null if it has none. */
    public function daysUntilExpiry(): ?int
    {
        if ($this->expires_on === null) {
            return null;
        }

        $expiry = CarbonImmutable::parse($this->expires_on->toDateString(), config('app.clinic_timezone', 'Asia/Manila'));

        return (int) round(self::clinicToday()->diffInDays($expiry));
    }

    /** What the admin sees: the lot number, else "Opening stock" or the batch number. */
    public function label(): string
    {
        return $this->lot_number ?? ($this->is_opening_stock ? 'Opening stock' : 'Batch #'.$this->id);
    }

    /** @return BelongsTo<MedicalSupply, $this> */
    public function supply(): BelongsTo
    {
        return $this->belongsTo(MedicalSupply::class, 'medical_supply_id');
    }

    /** @return HasMany<SupplyStockMovement, $this> */
    public function movements(): HasMany
    {
        return $this->hasMany(SupplyStockMovement::class, 'medical_supply_batch_id');
    }
}
