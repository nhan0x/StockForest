<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fulfillment_business_days', function (Blueprint $table): void {
            $table->string('business_date', 10)->primary();
            $table->string('status', 16)->default('open'); // open | closed
            $table->string('closed_by', 80)->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->text('note')->nullable();
            $table->timestamps();
        });

        Schema::create('fulfillment_print_sessions', function (Blueprint $table): void {
            $table->char('id', 26)->primary();
            $table->string('business_date', 10)->index();
            $table->unsignedInteger('session_number');
            $table->string('code', 40)->unique();
            $table->string('status', 20)->default('open'); // open | submitted | confirmed
            $table->string('source', 30)->default('manual'); // skill | manual | mixed
            $table->unsignedInteger('total_orders')->default(0);
            $table->unsignedInteger('total_units')->default(0);
            $table->string('submitted_by', 80)->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->string('confirmed_by', 80)->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->unsignedInteger('confirmation_revision')->default(0);
            $table->timestamps();

            $table->unique(['business_date', 'session_number']);
        });

        Schema::create('fulfillment_session_lines', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->char('session_id', 26)->index();
            $table->string('channel', 20); // Shopee | TikTok | OffPlatform
            $table->string('product_key', 24);
            $table->unsignedInteger('units');
            $table->string('slip_code', 40)->nullable();
            $table->timestamps();

            $table->unique(['session_id', 'channel', 'product_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fulfillment_session_lines');
        Schema::dropIfExists('fulfillment_print_sessions');
        Schema::dropIfExists('fulfillment_business_days');
    }
};
