<?php

namespace Database\Seeders;

use App\Models\Service;
use Illuminate\Database\Seeder;

/**
 * Adds the basic services pet owners book without a vet consultation and shows
 * them in booking. Safe to run again: a service that already exists (same name,
 * any letter case) is left as it is and only marked "Show in booking".
 *
 *   php artisan db:seed --class=BasicServicesSeeder
 */
class BasicServicesSeeder extends Seeder
{
    /** [name, description, estimated price]. The admin can correct prices on Manage Services. */
    public const SERVICES = [
        ['Anti-Rabies Vaccination', 'Yearly rabies shot for dogs and cats.', 350],
        ['5-in-1 / 6-in-1 Vaccine (Dog)', 'DHPPi+L: distemper, hepatitis, parvo, parainfluenza, leptospirosis.', 650],
        ['4-in-1 Vaccine (Cat)', 'FVRCP + chlamydia vaccine for cats.', 900],
        ['Kennel Cough Vaccine', 'Bordetella vaccine for dogs.', 700],
        ['Deworming', 'Treatment for intestinal worms.', 250],
        ['Tick and Flea Prevention', 'Spot-on, tablet or spray.', 450],
        ['Heartworm Prevention', 'Monthly heartworm preventive.', 500],
    ];

    /** Existing services that already cover a basic one (wellness check-up, spay/neuter). */
    public const ALSO_BOOKABLE = ['Check-up', 'Neutering'];

    public function run(): void
    {
        foreach (self::SERVICES as [$name, $description, $price]) {
            $service = $this->find($name);

            if ($service) {
                $service->update(['show_in_booking' => true]);
                $this->command?->line("  exists  {$service->name}");

                continue;
            }

            Service::create([
                'name' => $name,
                'description' => $description,
                'price' => $price,
                'is_active' => true,
                'show_in_booking' => true,
            ]);
            $this->command?->line("  added   {$name} (est. ₱{$price})");
        }

        foreach (self::ALSO_BOOKABLE as $name) {
            $this->find($name)?->update(['show_in_booking' => true]);
        }
    }

    private function find(string $name): ?Service
    {
        return Service::query()->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->first();
    }
}
