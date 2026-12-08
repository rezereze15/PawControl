<?php

namespace App\Models;

use App\Support\CustomerFaqChat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\Cache;

class Service extends Model
{
    /** The emergency fee: added to bills automatically, never picked by the vet. */
    public const EMERGENCY_FEE = 'Emergency Response';

    protected $fillable = ['name', 'description', 'price', 'is_active', 'show_in_booking'];

    protected static function booted(): void
    {
        // The customers' FAQ chat lists bookable services; refresh it on any change.
        $forget = fn () => Cache::forget(CustomerFaqChat::SERVICES_CACHE_KEY);
        static::saved($forget);
        static::deleted($forget);
    }

    /** The service holding the emergency fee's price, if the clinic has it. */
    public static function emergencyFee(): ?self
    {
        return self::query()->whereRaw('LOWER(name) = ?', [mb_strtolower(self::EMERGENCY_FEE)])->first();
    }

    public static function isEmergencyFee(?string $name): bool
    {
        return mb_strtolower(trim((string) $name)) === mb_strtolower(self::EMERGENCY_FEE);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'is_active' => 'boolean',
            'show_in_booking' => 'boolean',
        ];
    }

    /**
     * ERD: SERVICES * ── * MEDICAL_SUPPLIES, through SERVICES_MEDICAL_SUPPLIES.
     * The supplies this service uses. Each one's amount is $supply->pivot->quantity.
     */
    public function supplies(): BelongsToMany
    {
        return $this->belongsToMany(MedicalSupply::class, 'services_medical_supplies')
            ->withPivot('quantity')
            ->withTimestamps();
    }
}
