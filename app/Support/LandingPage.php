<?php

namespace App\Support;

use App\Models\Service;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The public landing page. The login, register and password-reset screens open as modals
 * over it, so they all render it through here and get the same services list.
 */
class LandingPage
{
    /** @param  array<string, mixed>  $props */
    public static function render(array $props = []): Response
    {
        return Inertia::render('landingpage', [
            'services' => fn () => self::services(),
            ...$props,
        ]);
    }

    /**
     * The services shown on the landing page (header dropdown, Services cards, footer):
     * the active ones, in the order the clinic added them. The admin's Manage Services page
     * decides which ones appear.
     *
     * @return list<array{name: string, description: string|null}>
     */
    public static function services(): array
    {
        return Service::query()
            ->where('is_active', true)
            ->orderBy('id')
            ->get(['name', 'description'])
            ->map(fn (Service $service) => [
                // The emergency service is open round the clock; say so on the public page.
                'name' => Service::isEmergencyFee($service->name) ? '24/7 '.$service->name : $service->name,
                'description' => $service->description,
            ])
            ->values()
            ->all();
    }
}
