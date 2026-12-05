<?php

namespace Tests\Feature;

use App\Models\Pet;
use App\Models\User;
use App\Services\SupabaseStorage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Data-transfer optimizations: gzip for pages and Inertia JSON, reused Supabase signed
 * URLs, and vet actions that reload only the props they change.
 */
class ResponsePerformanceTest extends TestCase
{
    public function test_pages_are_gzipped_for_clients_that_accept_it(): void
    {
        $vet = User::factory()->create(['role' => 'veterinarian', 'status' => 'Active']);

        $plain = $this->actingAs($vet)->get(route('dashboard.role', 'veterinarian'));
        $plain->assertOk()->assertHeaderMissing('Content-Encoding');

        $zipped = $this->actingAs($vet)->get(route('dashboard.role', 'veterinarian'), ['Accept-Encoding' => 'br, gzip, deflate']);
        $zipped->assertOk()->assertHeader('Content-Encoding', 'gzip');
        // Kept alongside Inertia's own Vary value.
        $this->assertContains('Accept-Encoding', $zipped->baseResponse->getVary());
        $this->assertContains('X-Inertia', $zipped->baseResponse->getVary());
        // Same page once unzipped (compared with a later plain request: Vite adds its font
        // preload tags only on the first render of a test run).
        $again = $this->actingAs($vet)->get(route('dashboard.role', 'veterinarian'));
        $this->assertSame($again->getContent(), gzdecode($zipped->getContent()));
        $this->assertLessThan(strlen($again->getContent()), strlen($zipped->getContent()));

        // gzip turned off explicitly.
        $this->actingAs($vet)->get(route('dashboard.role', 'veterinarian'), ['Accept-Encoding' => 'gzip;q=0, br'])
            ->assertHeaderMissing('Content-Encoding');
    }

    public function test_photo_links_reuse_a_signed_url_instead_of_asking_supabase_every_time(): void
    {
        config(['services.supabase.url' => 'https://project.supabase.test', 'services.supabase.secret_key' => 'sb_secret_test']);
        Http::fake(['*/object/sign/*' => Http::response(['signedURL' => '/object/sign/pet-profiles/pets/a.jpg?token=abc'])]);

        $owner = User::factory()->create(['role' => 'customer', 'status' => 'Active']);
        $pet = Pet::create(['petName' => 'Mingming', 'species' => 'Cat', 'breed' => 'Puspin', 'petOwnerID' => $owner->id]);
        $pet->forceFill(['photo_path' => 'pets/a.jpg', 'photo_disk' => SupabaseStorage::DISK])->save();
        $vet = User::factory()->create(['role' => 'veterinarian', 'status' => 'Active']);

        $this->actingAs($owner)->get(route('pets.photo.show', $pet))->assertRedirect('https://project.supabase.test/storage/v1/object/sign/pet-profiles/pets/a.jpg?token=abc');
        $this->actingAs($vet)->get(route('pets.photo.show', $pet))->assertRedirect();
        Http::assertSentCount(1);

        // Still checked on every request: a stranger gets nothing, cached URL or not.
        $stranger = User::factory()->create(['role' => 'customer', 'status' => 'Active']);
        $this->actingAs($stranger)->get(route('pets.photo.show', $pet))->assertForbidden();

        // A new photo has a new path, so it's signed fresh.
        $pet->forceFill(['photo_path' => 'pets/b.jpg'])->save();
        $this->actingAs($owner)->get(route('pets.photo.show', $pet))->assertRedirect();
        Http::assertSentCount(2);
    }

    public function test_a_vet_partial_reload_runs_only_the_queries_it_needs(): void
    {
        $vet = User::factory()->create(['role' => 'veterinarian', 'status' => 'Active']);

        DB::enableQueryLog();
        $this->actingAs($vet)->get(route('dashboard.role', 'veterinarian'))->assertOk();
        $full = count(DB::getQueryLog());

        DB::flushQueryLog();
        $this->actingAs($vet)->getInertiaProps(route('dashboard.role', 'veterinarian'), ['flash'])->assertOk();
        $partial = count(DB::getQueryLog());

        // Nothing but the request's own lookups (session user etc.): no dashboard queries.
        $this->assertLessThan($full, $partial);
        $this->assertLessThanOrEqual(2, $partial);
    }
}
