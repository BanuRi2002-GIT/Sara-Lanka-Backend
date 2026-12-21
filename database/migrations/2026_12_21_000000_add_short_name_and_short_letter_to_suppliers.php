<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Supplier screen: කෙටි නම (short name) and කෙ අකුර (short letter code, e.g. "A", "NB").
     * Both optional, so existing suppliers keep working.
     */
    public function up()
    {
        Schema::table('suppliers', function (Blueprint $table) {
            if (!Schema::hasColumn('suppliers', 'short_name')) {
                $table->string('short_name', 191)->nullable()->after('code');
            }
            if (!Schema::hasColumn('suppliers', 'short_letter')) {
                $table->string('short_letter', 10)->nullable()->after('name');
            }
        });
    }

    public function down()
    {
        Schema::table('suppliers', function (Blueprint $table) {
            foreach (['short_name', 'short_letter'] as $col) {
                if (Schema::hasColumn('suppliers', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
