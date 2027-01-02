<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UniversalLoaderTest extends TestCase
{
    use RefreshDatabase;

    public function test_universal_loader_is_rendered_on_guest_layout(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('id="vc-universal-loader"', false)
            ->assertSee('id="vc-universal-loader-bar"', false)
            ->assertSee('window.VoltcraftLoader', false);
    }

    public function test_universal_loader_is_rendered_on_dashboard_and_zakat_pages(): void
    {
        $user = User::factory()->create(['is_admin' => true]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('id="vc-universal-loader"', false)
            ->assertSee('id="vc-universal-loader-bar"', false)
            ->assertSee('window.VoltcraftLoader', false);

        $this->actingAs($user)
            ->get(route('zakat.index'))
            ->assertOk()
            ->assertSee('id="vc-universal-loader"', false)
            ->assertSee('id="vc-universal-loader-bar"', false);
    }
}
