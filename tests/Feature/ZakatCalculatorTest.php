<?php

namespace Tests\Feature;

use App\Models\CashAccount;
use App\Models\CashTransaction;
use App\Models\InventoryItem;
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

    public function test_authenticated_user_with_access_sees_db_cash_and_inventory_prefilled(): void
    {
        $user = User::factory()->create([
            'is_admin' => false,
            'accessible_pages' => ['cash', 'inventory'],
        ]);

        $account = CashAccount::factory()->create();
        CashTransaction::factory()->create([
            'cash_account_id' => $account->id,
            'type' => 'cash_in',
            'amount' => 50000,
        ]);
        CashTransaction::factory()->create([
            'cash_account_id' => $account->id,
            'type' => 'cash_out',
            'amount' => 12500.50,
        ]);

        InventoryItem::query()->create([
            'sku' => 'ZKT-1',
            'name' => 'Lithium Cell',
            'category' => 'Cells',
            'quantity_on_hand' => 10,
            'unit' => 'pcs',
            'reorder_point' => 2,
            'unit_cost' => 1500.25,
        ]);

        $deletedItem = InventoryItem::query()->create([
            'sku' => 'ZKT-DEL',
            'name' => 'Archived Cell',
            'category' => 'Cells',
            'quantity_on_hand' => 5,
            'unit' => 'pcs',
            'reorder_point' => 1,
            'unit_cost' => 9999,
        ]);
        $deletedItem->delete();

        $this->actingAs($user)
            ->get(route('zakat.index'))
            ->assertOk()
            ->assertSee('Zakat Calculator')
            ->assertSee('value="37499.50"', false)
            ->assertSee('data-db-value="37499.50"', false)
            ->assertSee('Use DB (Rs 37,499.50)')
            ->assertSee('value="15002.50"', false)
            ->assertSee('data-db-value="15002.50"', false)
            ->assertSee('Use DB (Rs 15,002.50)')
            ->assertDontSee('readonly', false)
            ->assertSee(route('zakat.index'), false);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Zakat Calculator')
            ->assertSee(route('zakat.index'), false);
    }

    public function test_user_without_cash_or_inventory_access_does_not_receive_db_totals(): void
    {
        $user = User::factory()->nonAdmin()->create([
            'accessible_pages' => [],
        ]);

        $account = CashAccount::factory()->create();
        CashTransaction::factory()->create([
            'cash_account_id' => $account->id,
            'type' => 'cash_in',
            'amount' => 88888,
        ]);

        InventoryItem::query()->create([
            'sku' => 'ZKT-SECRET',
            'name' => 'Secret Stock',
            'category' => 'Cells',
            'quantity_on_hand' => 1,
            'unit' => 'pcs',
            'reorder_point' => 0,
            'unit_cost' => 77777,
        ]);

        $this->actingAs($user)
            ->get(route('zakat.index'))
            ->assertOk()
            ->assertSee('Zakat Calculator')
            ->assertDontSee('88888')
            ->assertDontSee('77777')
            ->assertDontSee('Use DB (Rs');
    }
}
