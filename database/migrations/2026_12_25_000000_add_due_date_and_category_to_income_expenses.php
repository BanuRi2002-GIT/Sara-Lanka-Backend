<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ආදායම/වියදම dashboard:
 *  - due_date: when a new customer loan (අලුත් ණය) has to be paid back (shown in the loan SMS and the monthly SMS)
 *  - category: what an expense / income line is (expense | other_payment | salary | income)
 * Safe to run again.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('income_expenses', function (Blueprint $table) {
            if (!Schema::hasColumn('income_expenses', 'due_date')) {
                $table->date('due_date')->nullable();
            }
            if (!Schema::hasColumn('income_expenses', 'category')) {
                $table->string('category', 20)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('income_expenses', function (Blueprint $table) {
            if (Schema::hasColumn('income_expenses', 'due_date')) {
                $table->dropColumn('due_date');
            }
            if (Schema::hasColumn('income_expenses', 'category')) {
                $table->dropColumn('category');
            }
        });
    }
};
