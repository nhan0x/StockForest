<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_entries', function (Blueprint $table): void {
            $table->bigIncrements('seq');
            $table->string('module', 40);
            $table->string('action', 80);
            $table->string('category', 20)->default('data');
            $table->string('actor_name', 80);
            $table->string('subject_type', 60);
            $table->string('subject_id', 80);
            $table->string('subject_label', 160);
            $table->string('business_date', 10)->nullable()->index();
            $table->boolean('after_close')->default(false);
            $table->text('reason')->nullable();
            $table->json('changes')->nullable();
            $table->json('context')->nullable();
            $table->char('prev_hash', 64);
            $table->char('entry_hash', 64)->unique();
            $table->timestamp('occurred_at');

            $table->index(['module', 'action']);
            $table->index(['subject_type', 'subject_id']);
        });

        $driver = DB::getDriverName();
        if ($driver === 'sqlite') {
            DB::unprepared("
                CREATE TRIGGER audit_entries_no_update BEFORE UPDATE ON audit_entries
                BEGIN SELECT RAISE(ABORT, 'audit_entries is append-only'); END;
            ");
            DB::unprepared("
                CREATE TRIGGER audit_entries_no_delete BEFORE DELETE ON audit_entries
                BEGIN SELECT RAISE(ABORT, 'audit_entries is append-only'); END;
            ");
        } elseif ($driver === 'pgsql') {
            DB::unprepared("
                CREATE OR REPLACE FUNCTION sf_block_append_only() RETURNS trigger AS \$\$
                BEGIN
                    RAISE EXCEPTION '% is append-only', TG_TABLE_NAME;
                END;
                \$\$ LANGUAGE plpgsql;
            ");
            DB::unprepared('
                CREATE TRIGGER audit_entries_no_mutate
                BEFORE UPDATE OR DELETE ON audit_entries
                FOR EACH ROW EXECUTE FUNCTION sf_block_append_only();
            ');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_entries');
    }
};
