<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // [id, supplier_code, supplier_name, short_key, commission_type, commission_value]
    private const SUPPLIERS = [
        [61, 'ANB', 'DAMBULLA', 'A', 'Q', 6],
        [62, 'LX', null, 'L', 'Q', 8],
        [64, 'SBR', 'KANDY', 'S', 'S', 8],
        [82, 'N', 'NUWARA', 'N', 'S', 8],
        [83, 'H', 'HANWELLA', 'H', 'S', 8],
        [84, 'T', 'T', 'T', 'S', 8],
        [90, 'W', 'WANNI', 'W', 'S', 8],
        [92, 'ODE', 'DILANTHA', 'O', 'S', 8],
        [94, 'COL', 'COLOMBO', 'C', 'S', 8],
        [97, 'B', 'BANDARAWELA', 'B', 'S', 8],
        [102, 'D', 'DAMBULLA', 'D', 'S', 8],
    ];

    /**
     * Commission per supplier code, the only source of commission:
     *   commission_type Q = by quantity: commission_value is Rs. per kg
     *   commission_type S = by sales:    commission_value is % of the sale value
     */
    public function up()
    {
        Schema::create('supplier_commissions', function (Blueprint $table) {
            $table->id();
            $table->string('supplier_code', 191)->unique();
            $table->string('supplier_name', 191)->nullable();
            $table->string('short_key', 10)->nullable();
            $table->char('commission_type', 1);
            $table->decimal('commission_value', 10, 2);
            $table->timestamps();
        });

        $now = now();
        DB::table('supplier_commissions')->insert(array_map(fn ($s) => [
            'id' => $s[0],
            'supplier_code' => $s[1],
            'supplier_name' => $s[2],
            'short_key' => $s[3],
            'commission_type' => $s[4],
            'commission_value' => $s[5],
            'created_at' => $now,
            'updated_at' => $now,
        ], self::SUPPLIERS));

        $this->moveSettingsFromSuppliers($now);

        // Sales no longer send a kuliya; the column stays for the old records.
        if (DB::getDriverName() === 'mysql' && Schema::hasColumn('sales', 'Kuliya')) {
            DB::statement('ALTER TABLE `sales` ALTER COLUMN `Kuliya` SET DEFAULT 0');
        }
    }

    public function down()
    {
        Schema::dropIfExists('supplier_commissions');
    }

    /** An earlier version of the screen kept the setting on the suppliers table. */
    private function moveSettingsFromSuppliers($now): void
    {
        if (! Schema::hasColumn('suppliers', 'commission_type')) {
            return;
        }

        $rows = DB::table('suppliers')
            ->whereIn('commission_type', ['Q', 'S'])
            ->whereNotNull('commission_value')
            ->get(['code', 'name', 'short_letter', 'commission_type', 'commission_value']);

        foreach ($rows as $row) {
            DB::table('supplier_commissions')->insertOrIgnore([
                'supplier_code' => strtoupper(trim($row->code)),
                'supplier_name' => $row->name,
                'short_key' => $row->short_letter,
                'commission_type' => $row->commission_type,
                'commission_value' => $row->commission_value,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        Schema::table('suppliers', function (Blueprint $table) {
            $table->dropColumn(['short_letter', 'commission_type', 'commission_value']);
        });
    }
};
