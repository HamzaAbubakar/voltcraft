<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ZakatCalculatorTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('zakat.index'))->assertRedirect(route('login'));
    }

    public function test_authenticated_user_can_view_zakat_calculator_and_sidebar_link(): void
    {
        $user = User::factory()->nonAdmin()->create();

        $this->actingAs($user)
            ->get(route('zakat.index'))
            ->assertOk()
            ->assertSee('Zakat Calculator')
            ->assertSee('Total Zakat Due (2.5%)')
            ->assertSee('Silver Nisab')
            ->assertSee('Gold Nisab')
            ->assertSee(route('zakat.index'), false);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Zakat Calculator')
            ->assertSee(route('zakat.index'), false);
    }
}
