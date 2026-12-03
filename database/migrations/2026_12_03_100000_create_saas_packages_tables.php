<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Unified catalogue for website design packages, products and services.
 *
 * Additive and guarded: every table is created only when absent, so the
 * migration is safe to run on installations that already applied part of it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('saas_package_categories')) {
            Schema::create('saas_package_categories', function (Blueprint $table) {
                $table->id();
                $table->string('title');
                $table->string('slug')->unique();
                $table->string('icon')->nullable();
                $table->text('description')->nullable();
                $table->unsignedInteger('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->index(['is_active', 'sort_order']);
            });
        }

        if (! Schema::hasTable('saas_packages')) {
            Schema::create('saas_packages', function (Blueprint $table) {
                $table->id();
                $table->foreignId('category_id')->nullable()
                    ->constrained('saas_package_categories')->nullOnDelete();
                $table->string('title');
                $table->string('slug')->unique();
                $table->string('subtitle')->nullable();
                $table->text('description')->nullable();
                $table->unsignedBigInteger('price')->default(0);
                $table->unsignedBigInteger('discount_price')->nullable();
                $table->string('billing_cycle', 16)->default('one_time');
                $table->unsignedInteger('delivery_days')->nullable();
                $table->json('features')->nullable();
                $table->string('badge_text')->nullable();
                $table->boolean('is_featured')->default(false);
                $table->string('checkout_mode', 20)->default('order_request');
                $table->unsignedInteger('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->index(['category_id', 'is_active', 'sort_order']);
                $table->index(['is_featured', 'is_active']);
            });
        }

        if (! Schema::hasTable('saas_package_orders')) {
            Schema::create('saas_package_orders', function (Blueprint $table) {
                $table->id();
                $table->string('order_number', 40)->unique();
                $table->foreignId('saas_package_id')->nullable()
                    ->constrained('saas_packages')->nullOnDelete();
                $table->foreignId('site_id')->nullable()
                    ->constrained('sites')->nullOnDelete();
                $table->string('customer_name');
                $table->string('customer_phone', 32);
                $table->string('customer_email')->nullable();
                $table->string('domain_or_business')->nullable();
                $table->text('notes')->nullable();
                $table->unsignedBigInteger('amount')->default(0);
                $table->string('checkout_mode', 20)->default('order_request');
                $table->string('payment_status', 16)->default('unpaid');
                $table->string('gateway_ref')->nullable();
                $table->string('status', 16)->default('new');
                $table->text('admin_notes')->nullable();
                $table->timestamps();

                $table->index(['site_id', 'created_at']);
                $table->index(['status', 'created_at']);
                $table->index(['payment_status', 'created_at']);
                $table->index(['saas_package_id', 'created_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('saas_package_orders');
        Schema::dropIfExists('saas_packages');
        Schema::dropIfExists('saas_package_categories');
    }
};
