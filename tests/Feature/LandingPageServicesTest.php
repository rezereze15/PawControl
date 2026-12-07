<?php

namespace Tests\Feature;

use App\Models\Service;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The landing page's services (header dropdown, Services cards, footer) come from the
 * services table: only active ones, in the order they were added.
 */
class LandingPageServicesTest extends TestCase
{
    use RefreshDatabase;

    public function test_landing_page_lists_active_services_from_the_database(): void
    {
        Service::query()->delete();
        Service::create(['name' => 'Emergency Response', 'description' => 'Urgent care.', 'price' => 1500, 'is_active' => true]);
        Service::create(['name' => 'Grooming', 'description' => 'Bath and trim.', 'price' => 500, 'is_active' => true]);
        Service::create(['name' => 'Retired Service', 'description' => 'No longer offered.', 'price' => 100, 'is_active' => false]);

        $this->get('/')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('landingpage')
                ->where('services', [
                    ['name' => '24/7 Emergency Response', 'description' => 'Urgent care.'],
                    ['name' => 'Grooming', 'description' => 'Bath and trim.'],
                ]));
    }

    public function test_auth_modal_routes_also_get_the_services(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('landingpage')
                ->where('authModal', 'login')
                ->has('services', Service::query()->where('is_active', true)->count()));
    }
}
