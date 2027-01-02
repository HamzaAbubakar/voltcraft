@extends('layouts.dashboard')

@section('content')
@php($isEditing = $loan !== null)
<div class="mx-auto max-w-2xl space-y-6">
    <div class="border-b border-gray-800 pb-4">
        <a href="{{ route('loans.index') }}" class="text-xs text-gray-400 hover:text-white"><i class="fas fa-arrow-left mr-1"></i>Back to Loans Given</a>
        <h2 class="mt-2 text-xl font-bold text-white">{{ $isEditing ? 'Edit Loan' : 'Record Loan Given' }}</h2>
        <p class="mt-1 text-xs text-gray-400">Interest-free money given to someone. This deducts the amount from the selected cash account.</p>
    </div>

    @if ($errors->any())
        <div role="alert" class="rounded-lg border border-red-900 bg-red-950/40 px-4 py-3 text-sm text-red-300">
            <p class="font-semibold">Please correct the following:</p>
            <ul class="mt-2 list-inside list-disc space-y-1">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if ($cashAccounts->isEmpty())
        <div class="rounded-xl border border-gray-800 bg-gray-900 px-5 py-12 text-center">
            <p class="text-sm font-semibold text-gray-300">Add a cash account first</p>
            <p class="mt-1 text-xs text-gray-500">The loan amount must be linked to a cash account.</p>
            <a href="{{ route('cash.accounts.create') }}" class="mt-4 inline-flex rounded-lg bg-amber-500 px-4 py-2 text-xs font-bold text-gray-950 hover:bg-amber-400">Add Account</a>
        </div>
    @else
        <form method="POST" action="{{ $isEditing ? route('loans.update', $loan) : route('loans.store') }}" class="space-y-5 rounded-xl border border-gray-800 bg-gray-900 p-5 sm:p-7">
            @csrf
            @if ($isEditing)
                @method('PUT')
            @endif

            <div class="grid gap-5 sm:grid-cols-2">
                <div class="space-y-2">
                    <label for="borrower_name" class="block text-xs font-semibold text-gray-300">Borrower name</label>
                    <input id="borrower_name" name="borrower_name" value="{{ old('borrower_name', $loan?->borrower_name) }}" required maxlength="255" class="w-full rounded-lg border border-gray-700 bg-gray-950 px-3 py-2.5 text-sm text-white outline-none focus:border-amber-500">
                    @error('borrower_name')<p class="text-xs text-red-400">{{ $message }}</p>@enderror
                </div>
                <div class="space-y-2">
                    <label for="contact_info" class="block text-xs font-semibold text-gray-300">Contact information <span class="font-normal text-gray-500">Optional</span></label>
                    <input id="contact_info" name="contact_info" value="{{ old('contact_info', $loan?->contact_info) }}" maxlength="255" placeholder="Phone or email" class="w-full rounded-lg border border-gray-700 bg-gray-950 px-3 py-2.5 text-sm text-white outline-none placeholder:text-gray-600 focus:border-amber-500">
                    @error('contact_info')<p class="text-xs text-red-400">{{ $message }}</p>@enderror
                </div>
            </div>

            <div class="grid gap-5 sm:grid-cols-2">
                <div class="space-y-2">
                    <label for="amount" class="block text-xs font-semibold text-gray-300">Amount given (Rs)</label>
                    <input id="amount" name="amount" type="number" step="0.01" min="0.01" max="9999999999.99" value="{{ old('amount', $loan?->amount) }}" required class="w-full rounded-lg border border-gray-700 bg-gray-950 px-3 py-2.5 text-sm text-white outline-none focus:border-amber-500">
                    @error('amount')<p class="text-xs text-red-400">{{ $message }}</p>@enderror
                </div>
                <div class="space-y-2">
                    <label for="cash_account_id" class="block text-xs font-semibold text-gray-300">Given from cash account</label>
                    <select id="cash_account_id" name="cash_account_id" required class="w-full rounded-lg border border-gray-700 bg-gray-950 px-3 py-2.5 text-sm text-white outline-none focus:border-amber-500">
                        <option value="">Select an account</option>
                        @foreach ($cashAccounts as $account)
                            <option value="{{ $account->id }}" @selected((string) old('cash_account_id', $loan?->initialCashTransaction?->cash_account_id) === (string) $account->id)>
                                {{ $account->name }}{{ ! $account->is_active ? ' (Inactive)' : '' }}
                            </option>
                        @endforeach
                    </select>
                    @error('cash_account_id')<p class="text-xs text-red-400">{{ $message }}</p>@enderror
                </div>
            </div>

            <div class="grid gap-5 sm:grid-cols-2">
                <div class="space-y-2">
                    <label for="given_date" class="block text-xs font-semibold text-gray-300">Date given</label>
                    <input id="given_date" name="given_date" type="date" value="{{ old('given_date', $loan?->given_date?->format('Y-m-d') ?? now()->toDateString()) }}" required class="w-full rounded-lg border border-gray-700 bg-gray-950 px-3 py-2.5 text-sm text-white outline-none focus:border-amber-500 color-scheme-dark">
                    @error('given_date')<p class="text-xs text-red-400">{{ $message }}</p>@enderror
                </div>
                <div class="space-y-2">
                    <label for="due_date" class="block text-xs font-semibold text-gray-300">Expected return date</label>
                    <input id="due_date" name="due_date" type="date" value="{{ old('due_date', $loan?->due_date?->format('Y-m-d') ?? now()->addDays(30)->toDateString()) }}" required class="w-full rounded-lg border border-gray-700 bg-gray-950 px-3 py-2.5 text-sm text-white outline-none focus:border-amber-500 color-scheme-dark">
                    @error('due_date')<p class="text-xs text-red-400">{{ $message }}</p>@enderror
                </div>
            </div>

            <div class="space-y-2">
                <label for="notes" class="block text-xs font-semibold text-gray-300">Notes <span class="font-normal text-gray-500">Optional</span></label>
                <textarea id="notes" name="notes" rows="3" maxlength="5000" placeholder="Purpose or agreement details..." class="w-full rounded-lg border border-gray-700 bg-gray-950 px-3 py-2.5 text-sm text-white outline-none placeholder:text-gray-600 focus:border-amber-500">{{ old('notes', $loan?->notes) }}</textarea>
                @error('notes')<p class="text-xs text-red-400">{{ $message }}</p>@enderror
            </div>

            <p class="text-xs text-gray-500">No interest or commission is applied. The cash ledger will record a cash-out for the exact amount above.</p>

            <div class="flex justify-end gap-2 border-t border-gray-800 pt-5">
                <a href="{{ route('loans.index') }}" class="rounded-lg border border-gray-700 px-4 py-2.5 text-xs font-semibold text-gray-300 hover:bg-gray-800">Cancel</a>
                <button type="submit" class="rounded-lg bg-amber-500 px-4 py-2.5 text-xs font-bold text-gray-950 hover:bg-amber-400">{{ $isEditing ? 'Save Changes' : 'Record Loan' }}</button>
            </div>
        </form>
    @endif
</div>
@endsection
