<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Who gets the system's emails (day-end report, bill copies, printed-bill change alerts).
 * Entered in the app (top bar → 📧 ඊමේල්), so the addresses are not kept in the code.
 * Safe to run again.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('report_email_recipients')) {
            Schema::create('report_email_recipients', function (Blueprint $table) {
                $table->id();
                $table->string('email', 190)->unique();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('report_email_recipients');
    }
};
