<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('loans', function (Blueprint $table) {
            $table->id();
            $table->string('borrower_name');
            $table->string('contact_info')->nullable();
            $table->decimal('amount', 12, 2);
            $table->date('given_date');
            $table->date('due_date');
            $table->text('notes')->nullable();
            $table->string('status', 20)->default('active');
            $table->date('returned_date')->nullable();
            $table->foreignId('initial_cash_transaction_id')
                ->unique()
                ->constrained('cash_transactions')
                ->restrictOnDelete();
            $table->foreignId('return_cash_transaction_id')
                ->nullable()
                ->unique()
                ->constrained('cash_transactions')
                ->restrictOnDelete();
            $table->timestamps();

            $table->index(['status', 'due_date']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('loans');
    }
};
