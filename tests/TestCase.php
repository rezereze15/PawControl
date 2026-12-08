<?php

namespace Tests;

use App\Models\MedicalSupply;
use App\Support\SupplyStock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Testing\TestResponse;
use Inertia\Inertia;
use Inertia\Support\Header;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    /**
     * GET an Inertia page with the given props resolved, deferred ones included: the same
     * partial request the browser sends right after the first paint to load deferred props.
     *
     * @param  list<string>  $props
     */
    protected function getInertiaProps(string $url, array $props, string $component = 'Dashboard'): TestResponse
    {
        return $this->get($url, [
            Header::VERSION => (string) Inertia::getVersion(),
            Header::PARTIAL_COMPONENT => $component,
            Header::PARTIAL_ONLY => implode(',', $props),
        ]);
    }

    /**
     * A supply with $stock in one batch (no expiration date). Stock can't be typed in,
     * so tests add it the way the clinic does: by receiving a batch.
     *
     * @param  array<string, mixed>  $attributes  the supply's own fields
     */
    protected function supplyWithStock(array $attributes, int $stock): MedicalSupply
    {
        $supply = MedicalSupply::create($attributes);

        if ($stock > 0) {
            SupplyStock::receive($supply, ['quantity' => $stock]);
        }

        return $supply;
    }
}
