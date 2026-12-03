<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Non-destructive consolidation of the historical `products` and
 * `support_plans` records into the unified `saas_packages` catalogue.
 *
 * Source rows are never deleted or modified: the shop tables remain the
 * historical record, while saas_packages becomes the single commercial
 * catalogue used by the admin module, tenant API and storefront.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('saas_packages') || ! Schema::hasTable('saas_package_categories')) {
            return;
        }

        $now = now();

        $defaultCategoryId = $this->ensureCategory(
            'پکیج‌های طراحی سایت',
            'website-design-packages',
            'طراحی و توسعه وب‌سایت',
            10,
            $now
        );
        $supportCategoryId = $this->ensureCategory(
            'پشتیبانی و نگهداری',
            'support-plans',
            'پلن‌های پشتیبانی و نگهداری سایت',
            20,
            $now
        );

        if (Schema::hasTable('products')) {
            $products = DB::table('products')->orderBy('id')->get();

            foreach ($products as $product) {
                $type = (string) ($product->type ?? '');

                // Support-plan products are represented by the richer
                // support_plans rows below; do not duplicate them.
                if ($type === 'support_plan') {
                    continue;
                }

                $baseSlug = Str::slug((string) ($product->name_en ?? ''));
                if ($baseSlug === '') {
                    $baseSlug = 'product';
                }
                // Deterministic, collision-free and idempotent source identity.
                $slug = $baseSlug . '-p' . $product->id;

                $features = [];
                if (! empty($product->description)) {
                    $features[] = trim(strip_tags((string) $product->description));
                }

                DB::table('saas_packages')->updateOrInsert(
                    ['slug' => $slug],
                    [
                        'category_id' => $defaultCategoryId,
                        'title' => (string) ($product->name_fa ?? $product->name_en ?? ('محصول #' . $product->id)),
                        'subtitle' => $product->name_en ? (string) $product->name_en : null,
                        'description' => $product->description ? (string) $product->description : null,
                        'price' => (int) ($product->price_irr ?? 0),
                        'discount_price' => null,
                        'billing_cycle' => ! empty($product->is_one_time) ? 'one_time' : 'monthly',
                        'delivery_days' => null,
                        'features' => $features ? json_encode($features, JSON_UNESCAPED_UNICODE) : null,
                        'badge_text' => null,
                        'is_featured' => false,
                        'checkout_mode' => 'order_request',
                        'sort_order' => (int) $product->id,
                        'is_active' => (bool) ($product->is_active ?? true),
                        'updated_at' => $now,
                        'created_at' => $product->created_at ?? $now,
                    ]
                );
            }
        }

        if (Schema::hasTable('support_plans')) {
            $plans = DB::table('support_plans')->orderBy('id')->get();

            foreach ($plans as $plan) {
                $slug = 'support-plan-' . $plan->id;

                $features = [];
                if (! empty($plan->has_ticket)) {
                    $features[] = 'تیکت پشتیبانی';
                }
                if (! empty($plan->has_sms)) {
                    $features[] = 'پشتیبانی پیامکی';
                }
                if ((int) ($plan->duration_days ?? 0) > 0) {
                    $features[] = 'اعتبار ' . (int) $plan->duration_days . ' روزه';
                }

                DB::table('saas_packages')->updateOrInsert(
                    ['slug' => $slug],
                    [
                        'category_id' => $supportCategoryId,
                        'title' => (string) $plan->title,
                        'subtitle' => 'پلن پشتیبانی دوره‌ای',
                        'description' => null,
                        'price' => (int) ($plan->price ?? 0),
                        'discount_price' => null,
                        'billing_cycle' => 'monthly',
                        'delivery_days' => null,
                        'features' => $features ? json_encode($features, JSON_UNESCAPED_UNICODE) : null,
                        'badge_text' => null,
                        'is_featured' => false,
                        'checkout_mode' => 'order_request',
                        'sort_order' => (int) $plan->id,
                        'is_active' => true,
                        'updated_at' => $now,
                        'created_at' => $plan->created_at ?? $now,
                    ]
                );
            }
        }
    }

    public function down(): void
    {
        // Historical consolidation is intentionally not reversed.
    }

    private function ensureCategory(string $title, string $slug, string $description, int $sortOrder, $now): int
    {
        $existing = DB::table('saas_package_categories')->where('slug', $slug)->first();
        if ($existing) {
            return (int) $existing->id;
        }

        return (int) DB::table('saas_package_categories')->insertGetId([
            'title' => $title,
            'slug' => $slug,
            'icon' => null,
            'description' => $description,
            'sort_order' => $sortOrder,
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }
};
