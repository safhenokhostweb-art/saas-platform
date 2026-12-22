<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLE = 'canvas_asset_change_logs';
    private const INDEX_NAME = 'canvas_asset_change_logs_occurred_id_idx';

    public function up(): void
    {
        if (Schema::hasTable(self::TABLE) && !$this->indexExists(self::TABLE, self::INDEX_NAME)) {
            Schema::table(self::TABLE, function (Blueprint $table) {
                $table->index(['occurred_at', 'id'], self::INDEX_NAME);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable(self::TABLE) && $this->indexExists(self::TABLE, self::INDEX_NAME)) {
            Schema::table(self::TABLE, function (Blueprint $table) {
                $table->dropIndex(self::INDEX_NAME);
            });
        }
    }

    private function indexExists(string $table, string $indexName): bool
    {
        $driver = DB::getDriverName();

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            $rows = DB::select("SHOW INDEX FROM `{$table}` WHERE Key_name = ?", [$indexName]);
            return count($rows) > 0;
        }

        if ($driver === 'sqlite') {
            $rows = DB::select("PRAGMA index_list('{$table}')");
            foreach ($rows as $row) {
                if (($row->name ?? null) === $indexName) {
                    return true;
                }
            }
            return false;
        }

        return false;
    }
};
