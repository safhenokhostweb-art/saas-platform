<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Restricts default seeded motion graphics to paid access_type (ADR-087 / ADR-091)
     * so they are not served to customer sites without explicit site_asset_grants.
     */
    public function up(): void
    {
        if (Schema::hasTable('motion_graphics') && Schema::hasColumn('motion_graphics', 'access_type')) {
            DB::table('motion_graphics')
                ->whereIn('slug', ['hero-motion', 'business-growth-motion', 'solar-motion-graphic'])
                ->where(function ($query) {
                    $query->whereNull('access_type')->orWhere('access_type', '!=', 'free');
                })
                ->update([
                    'access_type' => 'paid',
                    'price' => DB::raw('CASE WHEN price IS NULL OR price = 0 THEN 290000 ELSE price END'),
                ]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Reverting would re-expose restricted motions without grants.
    }
};
