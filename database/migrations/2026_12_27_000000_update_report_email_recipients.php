<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Removes old addresses that must no longer receive any email, and adds the owner's address
// to a recipient list that was already saved in the 📧 panel.
return new class extends Migration
{
    private array $remove = ['nethmavilhan@gmail.com', 'wey.b32@gmail.com', 'shanthatrdrs@outlook.com'];
    private string $add = 'dilanthabandara.1979@gmail.com';

    public function up(): void
    {
        if (!Schema::hasTable('report_email_recipients')) {
            return;
        }
        DB::table('report_email_recipients')->whereIn(DB::raw('LOWER(TRIM(email))'), $this->remove)->delete();
        if (DB::table('report_email_recipients')->count() > 0
            && !DB::table('report_email_recipients')->where('email', $this->add)->exists()) {
            DB::table('report_email_recipients')->insert(['email' => $this->add, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
    }
};
