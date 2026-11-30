<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catalog_products', function (Blueprint $table): void {
            $table->string('key', 24)->primary();
            $table->string('name', 120);
            $table->string('short_name', 24);
            $table->string('barcode', 40)->nullable()->index();
            $table->string('salework_code', 80)->nullable()->unique();
            $table->boolean('in_statistics')->default(true);
            $table->boolean('deduct_stock')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catalog_products');
    }
};
