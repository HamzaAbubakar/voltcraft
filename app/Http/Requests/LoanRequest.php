<?php

namespace App\Http\Requests;

use App\Models\Loan;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class LoanRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, mixed>|string>
     */
    public function rules(): array
    {
        $loan = $this->route('loan');
        $cashAccountRule = Rule::exists('cash_accounts', 'id')
            ->where(function (Builder $query) use ($loan): void {
                $query->where('is_active', true);

                if ($loan instanceof Loan) {
                    $currentAccountId = $loan->initialCashTransaction()
                        ->value('cash_account_id');

                    if ($currentAccountId !== null) {
                        $query->orWhere('id', $currentAccountId);
                    }
                }
            });

        return [
            'cash_account_id' => ['required', 'integer', $cashAccountRule],
            'borrower_name' => ['required', 'string', 'max:255'],
            'contact_info' => ['nullable', 'string', 'max:255'],
            'amount' => [
                'required',
                'numeric',
                'min:0.01',
                'decimal:0,2',
                'max:9999999999.99',
            ],
            'given_date' => ['required', 'date_format:Y-m-d'],
            'due_date' => [
                'required',
                'date_format:Y-m-d',
                'after_or_equal:given_date',
            ],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
