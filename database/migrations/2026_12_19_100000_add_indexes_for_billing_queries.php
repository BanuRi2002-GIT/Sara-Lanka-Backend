<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Indexes for the queries that run on every bill line, print, edit and report.
     * [table => [index name => columns]]
     */
    private const INDEXES = [
        'sales' => [
            'idx_sales_open_line' => ['customer_code', 'item_code', 'supplier_code'],
            'idx_sales_supplier_code' => ['supplier_code'],
            'idx_sales_bill_no' => ['bill_no'],
            'idx_sales_supplier_bill_no' => ['supplier_bill_no'],
            'idx_sales_code' => ['code'],
        ],
        'sales_histories' => [
            'idx_sales_histories_code' => ['code'],
            'idx_sales_histories_bill_no' => ['bill_no'],
            'idx_sales_histories_customer_code' => ['customer_code'],
            'idx_sales_histories_item_code' => ['item_code'],
            'idx_sales_histories_supplier_code' => ['supplier_code'],
        ],
        'grn_entries' => [
            'idx_grn_entries_code' => ['code'],
            'idx_grn_entries_item_code' => ['item_code'],
            'idx_grn_entries_supplier_code' => ['supplier_code'],
        ],
        'items' => ['idx_items_no' => ['no']],
        'customers' => ['idx_customers_short_name' => ['short_name']],
        'customers_loans' => ['idx_customers_loans_short_name' => ['customer_short_name']],
        'bill_links' => ['idx_bill_links_token' => ['token']],
        'supplier_bill_links' => [
            'idx_supplier_bill_links_token' => ['token'],
            'idx_supplier_bill_links_bill_no' => ['bill_no'],
        ],
    ];

    /**
     * Characters indexed of a long text column. Shorter in an index on several columns:
     * a MyISAM key may hold 1000 bytes in all, and utf8mb4 counts 4 bytes per character.
     */
    private const PREFIX = 100;
    private const PREFIX_COMPOSITE = 50;

    public function up()
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        foreach (self::INDEXES as $table => $indexes) {
            foreach ($indexes as $name => $columns) {
                try {
                    $this->addIndex($table, $name, $columns);
                } catch (\Throwable $e) {
                    // A missing index only makes a query slower: never fail the deploy for it
                    Log::warning("Index {$name} on {$table} was not added: " . $e->getMessage());
                }
            }
        }
    }

    public function down()
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        foreach (self::INDEXES as $table => $indexes) {
            foreach (array_keys($indexes) as $name) {
                if (Schema::hasTable($table) && $this->indexExists($table, $name)) {
                    DB::statement("ALTER TABLE `{$table}` DROP INDEX `{$name}`");
                }
            }
        }
    }

    private function addIndex(string $table, string $name, array $columns): void
    {
        if (! Schema::hasTable($table)) {
            Log::warning("Index {$name} skipped: table {$table} does not exist");
            return;
        }

        $info = collect(DB::select(
            'SELECT COLUMN_NAME AS name, DATA_TYPE AS type, CHARACTER_MAXIMUM_LENGTH AS length
             FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
            [$table]
        ))->keyBy(fn ($column) => strtolower($column->name));

        $prefix = count($columns) > 1 ? self::PREFIX_COMPOSITE : self::PREFIX;
        $parts = [];
        foreach ($columns as $column) {
            $details = $info->get(strtolower($column));
            if (! $details) {
                Log::warning("Index {$name} skipped: column {$table}.{$column} does not exist");
                return;
            }
            $isLongText = $details->length !== null && (int) $details->length > $prefix;
            $parts[] = "`{$column}`" . ($isLongText ? "({$prefix})" : '');
        }

        if ($this->indexExists($table, $name) || $this->columnsAlreadyIndexed($table, $columns)) {
            return;
        }

        DB::statement("ALTER TABLE `{$table}` ADD INDEX `{$name}` (" . implode(', ', $parts) . ')');
    }

    private function indexExists(string $table, string $name): bool
    {
        return DB::select(
            'SELECT 1 FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ? LIMIT 1',
            [$table, $name]
        ) !== [];
    }

    /** Is there already an index, under any name, that starts with these columns? */
    private function columnsAlreadyIndexed(string $table, array $columns): bool
    {
        $wanted = array_map('strtolower', $columns);

        return collect(DB::select(
            'SELECT INDEX_NAME AS name, COLUMN_NAME AS col FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? ORDER BY INDEX_NAME, SEQ_IN_INDEX',
            [$table]
        ))->groupBy('name')->contains(
            fn ($rows) => $rows->take(count($wanted))->map(fn ($row) => strtolower((string) $row->col))->values()->all() === $wanted
        );
    }
};
