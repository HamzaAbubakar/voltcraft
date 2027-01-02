<?php

namespace Tests\Feature;

use App\Models\CashAccount;
use App\Models\CashTransaction;
use App\Models\Loan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoanModuleTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_and_unauthorized_user_is_forbidden(): void
    {
        $this->get(route('loans.index'))->assertRedirect(route('login'));

        $user = User::factory()->nonAdmin()->create(['accessible_pages' => []]);
        $this->actingAs($user)->get(route('loans.index'))->assertForbidden();
    }

    public function test_admin_can_record_edit_and_mark_loan_returned_updating_cash_ledger(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $accountA = CashAccount::factory()->create(['name' => 'Main Cash']);
        $accountB = CashAccount::factory()->create(['name' => 'Bank']);

        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Loans Given')
            ->assertSee(route('loans.index'), false);

        // 1. Record loan given -> cash_out
        $this->actingAs($admin)
            ->post(route('loans.store'), [
                'cash_account_id' => $accountA->id,
                'borrower_name' => 'Ali Khan',
                'contact_info' => '0300-1234567',
                'amount' => '15000.00',
                'given_date' => '2027-01-01',
                'due_date' => '2027-03-01',
                'notes' => 'Temporary help for shop',
            ])
            ->assertRedirect(route('loans.index'));

        $loan = Loan::query()->sole();
        $initialTx = CashTransaction::query()->findOrFail($loan->initial_cash_transaction_id);

        $this->assertSame('active', $loan->status);
        $this->assertSame('cash_out', $initialTx->type);
        $this->assertSame('15000.00', number_format((float) $initialTx->amount, 2, '.', ''));
        $this->assertSame($accountA->id, $initialTx->cash_account_id);

        // 2. Edit active loan -> synchronizes cash_out
        $this->actingAs($admin)
            ->put(route('loans.update', $loan), [
                'cash_account_id' => $accountB->id,
                'borrower_name' => 'Ali Khan Updated',
                'contact_info' => '0300-7654321',
                'amount' => '20000.00',
                'given_date' => '2027-01-02',
                'due_date' => '2027-04-02',
                'notes' => 'Adjusted amount',
            ])
            ->assertRedirect(route('loans.index'));

        $loan->refresh();
        $initialTx->refresh();

        $this->assertSame('Ali Khan Updated', $loan->borrower_name);
        $this->assertSame('20000.00', number_format((float) $initialTx->amount, 2, '.', ''));
        $this->assertSame($accountB->id, $initialTx->cash_account_id);
        $this->assertSame('cash_out', $initialTx->type);

        // 3. Mark returned -> cash_in for exact amount
        $this->actingAs($admin)
            ->post(route('loans.return.store', $loan), [
                'cash_account_id' => $accountA->id,
                'returned_date' => '2027-02-15',
            ])
            ->assertRedirect(route('loans.index'));

        $loan->refresh();
        $returnTx = CashTransaction::query()->findOrFail($loan->return_cash_transaction_id);

        $this->assertSame('returned', $loan->status);
        $this->assertSame('cash_in', $returnTx->type);
        $this->assertSame('20000.00', number_format((float) $returnTx->amount, 2, '.', ''));
        $this->assertSame($accountA->id, $returnTx->cash_account_id);

        // Returned loans cannot be edited or returned again
        $this->actingAs($admin)->get(route('loans.edit', $loan))->assertNotFound();
        $this->actingAs($admin)->get(route('loans.return.create', $loan))->assertNotFound();

        $this->actingAs($admin)
            ->get(route('loans.index'))
            ->assertOk()
            ->assertSee('Ali Khan Updated')
            ->assertSee('Returned');
    }

    public function test_date_validation_rejects_invalid_due_and_return_dates(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $account = CashAccount::factory()->create();

        $this->actingAs($admin)
            ->post(route('loans.store'), [
                'cash_account_id' => $account->id,
                'borrower_name' => 'Bilal',
                'amount' => '1000.00',
                'given_date' => '2027-02-10',
                'due_date' => '2027-02-01',
            ])
            ->assertSessionHasErrors('due_date');

        $this->actingAs($admin)->post(route('loans.store'), [
            'cash_account_id' => $account->id,
            'borrower_name' => 'Bilal',
            'amount' => '1000.00',
            'given_date' => '2027-02-10',
            'due_date' => '2027-03-10',
        ]);

        $loan = Loan::query()->sole();

        $this->actingAs($admin)
            ->post(route('loans.return.store', $loan), [
                'cash_account_id' => $account->id,
                'returned_date' => '2027-02-05',
            ])
            ->assertSessionHasErrors('returned_date');
    }
}
