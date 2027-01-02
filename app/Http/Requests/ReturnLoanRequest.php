<?php

namespace App\Http\Requests;

use App\Models\Loan;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReturnLoanRequest extends FormRequest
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
        $returnedDateRules = ['required', 'date_format:Y-m-d'];

        if ($loan instanceof Loan) {
            $returnedDateRules[] = 'after_or_equal:'.$loan->given_date->toDateString();
        }

        return [
            'cash_account_id' => [
                'required',
                'integer',
                Rule::exists('cash_accounts', 'id')->where('is_active', true),
            ],
            'returned_date' => $returnedDateRules,
        ];
    }
}
