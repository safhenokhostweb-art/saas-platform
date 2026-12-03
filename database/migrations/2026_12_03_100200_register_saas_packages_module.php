<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Registers the `saas_packages` module and grants it to the owner site
 * (safhenokhost.ir). Entitlement stays in site_modules: only sites with an
 * active row may call the tenant catalogue API or render the Canvas block.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('modules')) {
            return;
        }

        $now = now();

        $data = [
            'slug' => 'saas_packages',
            'title' => 'پکیج‌ها و خدمات طراحی سایت',
            'description' => 'کاتالوگ یکپارچه پکیج‌های طراحی سایت، محصولات و خدمات؛ مدیریت سفارش و پیش‌فاکتور و فروش از ویترین سایت مالک.',
            'is_active' => true,
            'type' => 'core',
            'category' => 'content',
            'updated_at' => $now,
        ];

        foreach (['free_assignable' => true, 'license_required' => false, 'marketplace_visible' => false] as $column => $value) {
            if (Schema::hasColumn('modules', $column)) {
                $data[$column] = $value;
            }
        }

        $moduleId = DB::table('modules')->where('slug', 'saas_packages')->value('id');
        if ($moduleId) {
            DB::table('modules')->where('id', $moduleId)->update($data);
        } else {
            $data['created_at'] = $now;
            $moduleId = DB::table('modules')->insertGetId($data);
        }

        if (! $moduleId || ! Schema::hasTable('site_modules') || ! Schema::hasTable('sites')) {
            return;
        }

        $siteId = null;
        if (Schema::hasColumn('sites', 'domain')) {
            $siteId = DB::table('sites')
                ->where('domain', 'like', '%safhenokhost.ir%')
                ->orderBy('id')
                ->value('id');
        }

        if (! $siteId && Schema::hasTable('site_domains')) {
            $domainQuery = DB::table('site_domains')->where('domain', 'like', '%safhenokhost.ir%');
            if (Schema::hasColumn('site_domains', 'is_primary')) {
                $domainQuery->orderByDesc('is_primary');
            }
            $siteId = $domainQuery->orderBy('id')->value('site_id');
        }

        if (! $siteId) {
            return;
        }

        $existing = DB::table('site_modules')
            ->where('site_id', $siteId)
            ->where('module_id', $moduleId)
            ->first();

        $pivot = [
            'is_active' => true,
            'updated_at' => $now,
            'created_at' => $existing->created_at ?? $now,
        ];
        if (Schema::hasColumn('site_modules', 'deployment_status')) {
            $pivot['deployment_status'] = $existing->deployment_status ?? 'installed';
        }
        if (Schema::hasColumn('site_modules', 'activated_at')) {
            $pivot['activated_at'] = $existing->activated_at ?? $now;
        }

        DB::table('site_modules')->updateOrInsert(
            ['site_id' => $siteId, 'module_id' => $moduleId],
            $pivot
        );
    }

    public function down(): void
    {
        // Module registration and the owner-site entitlement are historical
        // commercial state; removal is intentionally not automated.
    }
};
