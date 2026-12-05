<?php

namespace Tests;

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
}
