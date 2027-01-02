<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'borrower_name',
    'contact_info',
    'amount',
    'given_date',
    'due_date',
    'notes',
    'status',
    'returned_date',
    'initial_cash_transaction_id',
    'return_cash_transaction_id',
])]
class Loan extends Model
{
    /**
     * Get the cash-out transaction recorded when the loan was given.
     *
     * @return BelongsTo<CashTransaction, $this>
     */
    public function initialCashTransaction(): BelongsTo
    {
        return $this->belongsTo(CashTransaction::class, 'initial_cash_transaction_id');
    }

    /**
     * Get the cash-in transaction recorded when the loan was returned.
     *
     * @return BelongsTo<CashTransaction, $this>
     */
    public function returnCashTransaction(): BelongsTo
    {
        return $this->belongsTo(CashTransaction::class, 'return_cash_transaction_id');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'given_date' => 'date',
            'due_date' => 'date',
            'returned_date' => 'date',
        ];
    }
}
