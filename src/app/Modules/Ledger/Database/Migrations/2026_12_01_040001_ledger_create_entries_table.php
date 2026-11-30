<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ledger_baselines', function (Blueprint $table): void {
            $table->char('id', 26)->primary();
            $table->string('code', 40)->unique();
            $table->string('business_date', 10)->index();
            $table->timestamp('established_at');
        });

        Schema::create('ledger_baseline_lines', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->char('baseline_id', 26)->index();
            $table->string('product_key', 24);
            $table->integer('units');

            $table->unique(['baseline_id', 'product_key']);
        });

        Schema::create('ledger_entries', function (Blueprint $table): void {
            $table->bigIncrements('seq');
            $table->string('code', 40)->unique();
            $table->string('business_date', 10)->index();
            $table->string('product_key', 24)->index();
            $table->integer('signed_units');
            $table->string('entry_type', 32); // order_export, gift, replacement, return_in, adjustment, area_transfer
            $table->string('source_type', 40);
            $table->string('source_id', 80);
            $table->string('source_key', 160)->unique(); // prevents duplicate posting for same source + product
            $table->boolean('is_history')->default(false);
            $table->boolean('after_close')->default(false);
            $table->text('reason')->nullable();
            $table->string('actor_name', 80);
            $table->timestamp('effective_at');

            $table->index(['source_type', 'source_id']);
        });

        $driver = DB::getDriverName();
        if ($driver === 'sqlite') {
            DB::unprepared("
                CREATE TRIGGER ledger_entries_no_update BEFORE UPDATE ON ledger_entries
                BEGIN SELECT RAISE(ABORT, 'ledger_entries is append-only'); END;
            ");
            DB::unprepared("
                CREATE TRIGGER ledger_entries_no_delete BEFORE DELETE ON ledger_entries
                BEGIN SELECT RAISE(ABORT, 'ledger_entries is append-only'); END;
            ");
        } elseif ($driver === 'pgsql') {
            DB::unprepared('
                CREATE TRIGGER ledger_entries_no_mutate
                BEFORE UPDATE OR DELETE ON ledger_entries
                FOR EACH ROW EXECUTE FUNCTION sf_block_append_only();
            ');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ledger_entries');
        Schema::dropIfExists('ledger_baseline_lines');
        Schema::dropIfExists('ledger_baselines');
    }
};
