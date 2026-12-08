<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * ERD: MEDICAL_SUPPLIES. Laravel finds the `medical_supplies` table from the class name.
 *
 * Stock is not a column anyone can type in: it is the total left in the supply's usable
 * batches (see MedicalSupplyBatch). Read it as $supply->stock_quantity.
 *
 * @property-read bool $has_batches only when loaded with withExists('batches as has_batches')
 */
class MedicalSupply extends Model
{
    /** Categories the admin can pick from. Add a new one here; no database change needed. */
    public const CATEGORIES = ['Medication', 'Vaccine', 'IV & Fluids', 'Surgical', 'Diagnostic', 'Consumable'];

    /** Units the admin can pick from. Shown on the home screen, e.g. "3 pcs left". */
    public const UNITS = ['pcs', 'box', 'pack', 'bottle', 'vial', 'bag', 'tablet', 'ml'];

    /** A batch of these must have an expiration date. Others (gloves, gauze) may not expire. */
    public const EXPIRY_REQUIRED_CATEGORIES = ['Medication', 'Vaccine', 'IV & Fluids', 'Diagnostic'];

    /** A batch "expires soon" when its expiration date is this many days away or fewer. */
    public const EXPIRING_SOON_DAYS = 30;

    protected $fillable = [
        'name',
        'description',
        'category',
        'unit_of_measure',
        'reorder_level',
        'unit_price',
        'is_active',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'reorder_level' => 'integer',
            'unit_price' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public static function requiresExpiryDate(?string $category): bool
    {
        return in_array($category, self::EXPIRY_REQUIRED_CATEGORIES, true);
    }

    /** "1 vial", "3 vials", "2 boxes"; pcs and ml never change (same as units.js). */
    public function unitLabel(int $quantity): string
    {
        $unit = $this->unit_of_measure;

        if ($quantity === 1 || in_array($unit, ['pcs', 'ml'], true)) {
            return $unit;
        }

        return $unit === 'box' ? 'boxes' : $unit.'s';
    }

    /**
     * Usable stock. Comes from withStock() when the query used it (no extra query);
     * otherwise it is counted from the batches now. Saving never writes it.
     *
     * @return Attribute<int, never>
     */
    protected function stockQuantity(): Attribute
    {
        return Attribute::get(fn (mixed $value): int => $value !== null
            ? (int) $value
            : (int) $this->batches()->usable()->sum('quantity_left'));
    }

    /**
     * SQL for one supply's usable stock, for use inside a query on medical_supplies:
     * SUM(quantity_left) of its batches that are not disposed and not expired (0 if none).
     *
     * @return Builder<MedicalSupplyBatch>
     */
    public static function usableStockQuery(): Builder
    {
        return MedicalSupplyBatch::query()
            ->selectRaw('COALESCE(SUM(quantity_left), 0)')
            ->whereColumn('medical_supply_batches.medical_supply_id', 'medical_supplies.id')
            ->usable();
    }

    /**
     * Adds stock_quantity to every supply the query loads, in the same query.
     * Use it as MedicalSupply::query()->withStock(); call it after any select().
     *
     * @param  Builder<MedicalSupply>  $query
     */
    #[Scope]
    protected function withStock(Builder $query): void
    {
        $query->addSelect(['stock_quantity' => self::usableStockQuery()]);
    }

    /**
     * Supplies that need restocking: still in use, and their usable stock is at or below
     * their reorder level. Use it as MedicalSupply::query()->lowStock().
     *
     * @param  Builder<MedicalSupply>  $query
     */
    #[Scope]
    protected function lowStock(Builder $query): void
    {
        $query->where('medical_supplies.is_active', true)
            // Each supply's own reorder level >= its usable stock, i.e. stock <= reorder level.
            ->where('medical_supplies.reorder_level', '>=', self::usableStockQuery());
    }

    /** Same rule as lowStock() above, but for one supply that is already loaded. */
    public function isLowStock(): bool
    {
        return $this->is_active && $this->stock_quantity <= $this->reorder_level;
    }

    /**
     * Every delivery of this supply, including used-up and disposed ones.
     *
     * @return HasMany<MedicalSupplyBatch, $this>
     */
    public function batches(): HasMany
    {
        return $this->hasMany(MedicalSupplyBatch::class);
    }

    /**
     * The stock history, oldest first unless the query orders it.
     *
     * @return HasMany<SupplyStockMovement, $this>
     */
    public function stockMovements(): HasMany
    {
        return $this->hasMany(SupplyStockMovement::class);
    }

    /** The services that use this supply. Each one's amount is $service->pivot->quantity. */
    public function services(): BelongsToMany
    {
        return $this->belongsToMany(Service::class, 'services_medical_supplies')
            ->withPivot('quantity')
            ->withTimestamps();
    }
}
