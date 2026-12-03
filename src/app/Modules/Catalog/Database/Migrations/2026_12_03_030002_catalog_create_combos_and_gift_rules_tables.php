<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catalog_combos', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 64)->unique();
            $table->string('name', 160);
            $table->json('components');
            $table->string('status', 40)->default('Đã xác nhận');
            $table->text('note')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('catalog_gift_rules', function (Blueprint $table): void {
            $table->id();
            $table->string('campaign_period', 40);
            $table->string('main_product_key', 24)->index();
            $table->unsignedInteger('min_buy_qty')->default(1);
            $table->json('gift_items');
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catalog_gift_rules');
        Schema::dropIfExists('catalog_combos');
    }
};
