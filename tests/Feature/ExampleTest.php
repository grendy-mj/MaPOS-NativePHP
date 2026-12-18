<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Mechanisms\HandleRequests\EndpointResolver;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_returns_a_successful_response(): void
    {
        $response = $this->get(route('home'));

        $response->assertRedirect(route('login'));
    }

    public function test_both_livewire_script_routes_are_available(): void
    {
        $this->get(EndpointResolver::scriptPath(false))->assertOk();
        $this->get(EndpointResolver::scriptPath(true))->assertOk();
    }
}
