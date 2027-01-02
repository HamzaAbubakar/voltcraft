<?php

namespace App\Http\Controllers;

use App\Http\Requests\LoanRequest;
use App\Http\Requests\ReturnLoanRequest;
use App\Models\CashAccount;
use App\Models\CashTransaction;
use App\Models\Loan;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LoanController extends Controller
{
    public function index(): View
    {
        return view('loans.index', [
            'loans' => Loan::query()
                ->with([
                    'initialCashTransaction.cashAccount',
                    'returnCashTransaction.cashAccount',
                ])
                ->orderBy('status')
                ->orderBy('due_date')
                ->orderBy('id')
                ->paginate(15)
                ->withQueryString(),
            'activeLoanTotal' => Loan::query()
                ->where('status', 'active')
                ->sum('amount'),
            'activeLoanCount' => Loan::query()
                ->where('status', 'active')
                ->count(),
        ]);
    }

    public function create(): View
    {
        return view('loans.form', [
            'loan' => null,
            'cashAccounts' => CashAccount::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name', 'is_active']),
        ]);
    }

    public function store(LoanRequest $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $validated = $request->validated();

        DB::transaction(function () use ($validated, $user): void {
            $cashTransaction = CashTransaction::create([
                'cash_account_id' => $validated['cash_account_id'],
                'recorded_by_user_id' => $user->id,
                'type' => 'cash_out',
                'amount' => $validated['amount'],
                'description' => 'Loan given to '.$validated['borrower_name'],
                'note' => $validated['notes'] ?? null,
                'transaction_date' => $validated['given_date'],
            ]);

            Loan::create([
                'borrower_name' => $validated['borrower_name'],
                'contact_info' => $validated['contact_info'] ?? null,
                'amount' => $validated['amount'],
                'given_date' => $validated['given_date'],
                'due_date' => $validated['due_date'],
                'notes' => $validated['notes'] ?? null,
                'initial_cash_transaction_id' => $cashTransaction->id,
            ]);
        });

        return redirect()
            ->route('loans.index')
            ->with('success', 'Loan recorded and cash balance updated.');
    }

    public function edit(Loan $loan): View
    {
        abort_unless($loan->status === 'active', 404);
        $loan->load('initialCashTransaction');

        return view('loans.form', [
            'loan' => $loan,
            'cashAccounts' => CashAccount::query()
                ->where(function ($query) use ($loan): void {
                    $query->where('is_active', true)
                        ->orWhereKey($loan->initialCashTransaction->cash_account_id);
                })
                ->orderBy('name')
                ->get(['id', 'name', 'is_active']),
        ]);
    }

    public function update(LoanRequest $request, Loan $loan): RedirectResponse
    {
        $validated = $request->validated();

        DB::transaction(function () use ($validated, $loan): void {
            $lockedLoan = Loan::query()
                ->lockForUpdate()
                ->findOrFail($loan->id);

            if ($lockedLoan->status !== 'active') {
                throw ValidationException::withMessages([
                    'loan' => 'A returned loan cannot be edited.',
                ]);
            }

            CashTransaction::query()
                ->whereKey($lockedLoan->initial_cash_transaction_id)
                ->lockForUpdate()
                ->firstOrFail()
                ->update([
                    'cash_account_id' => $validated['cash_account_id'],
                    'amount' => $validated['amount'],
                    'description' => 'Loan given to '.$validated['borrower_name'],
                    'note' => $validated['notes'] ?? null,
                    'transaction_date' => $validated['given_date'],
                ]);

            $lockedLoan->update([
                'borrower_name' => $validated['borrower_name'],
                'contact_info' => $validated['contact_info'] ?? null,
                'amount' => $validated['amount'],
                'given_date' => $validated['given_date'],
                'due_date' => $validated['due_date'],
                'notes' => $validated['notes'] ?? null,
            ]);
        });

        return redirect()
            ->route('loans.index')
            ->with('success', 'Loan updated and cash ledger synchronized.');
    }

    public function createReturn(Loan $loan): View
    {
        abort_unless($loan->status === 'active', 404);
        $loan->load('initialCashTransaction.cashAccount');

        return view('loans.return', [
            'loan' => $loan,
            'cashAccounts' => CashAccount::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name']),
        ]);
    }

    public function storeReturn(ReturnLoanRequest $request, Loan $loan): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $validated = $request->validated();

        DB::transaction(function () use ($validated, $loan, $user): void {
            $lockedLoan = Loan::query()
                ->lockForUpdate()
                ->findOrFail($loan->id);

            if ($lockedLoan->status !== 'active') {
                throw ValidationException::withMessages([
                    'loan' => 'This loan has already been marked as returned.',
                ]);
            }

            $cashTransaction = CashTransaction::create([
                'cash_account_id' => $validated['cash_account_id'],
                'recorded_by_user_id' => $user->id,
                'type' => 'cash_in',
                'amount' => $lockedLoan->amount,
                'description' => 'Loan returned by '.$lockedLoan->borrower_name,
                'note' => 'Interest-free loan returned: Rs '.number_format((float) $lockedLoan->amount, 2, '.', ''),
                'transaction_date' => $validated['returned_date'],
            ]);

            $lockedLoan->update([
                'status' => 'returned',
                'returned_date' => $validated['returned_date'],
                'return_cash_transaction_id' => $cashTransaction->id,
            ]);
        });

        return redirect()
            ->route('loans.index')
            ->with('success', 'Loan marked as returned and cash balance updated.');
    }
}
