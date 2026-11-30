<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('role', 24)->default('nhan-vien')->index()->after('password');
            $table->boolean('is_active')->default(true)->index()->after('role');
            $table->timestamp('locked_at')->nullable()->after('is_active');
            $table->timestamp('last_login_at')->nullable()->after('locked_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['role', 'is_active', 'locked_at', 'last_login_at']);
        });
    }
};
