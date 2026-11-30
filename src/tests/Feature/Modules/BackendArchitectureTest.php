<?php

namespace Tests\Feature\Modules;

use App\Modules\Audit\Infrastructure\Persistence\Trail\AuditEntryRecord;
use App\Modules\Audit\Infrastructure\Persistence\Trail\DbAuditRecorder;
use App\Modules\Catalog\Contracts\ProductCatalog;
use App\Modules\Catalog\Database\Seeders\CatalogDemoSeeder;
use App\Modules\Fulfillment\Application\Day\CloseBusinessDayCommand;
use App\Modules\Fulfillment\Application\PrintSession\ConfirmPrintSessionCommand;
use App\Modules\Fulfillment\Application\PrintSession\SubmitPrintSessionCommand;
use App\Modules\Ledger\Contracts\StockQuery;
use App\Modules\Ledger\Infrastructure\Persistence\Entry\LedgerEntryRecord;
use App\Modules\ModuleRegistry;
use App\Modules\SharedKernel\Application\Port\CommandBus;
use App\Modules\SharedKernel\Domain\Exception\DomainException;
use App\Modules\SharedKernel\Domain\Exception\SharedError;
use App\Modules\SharedKernel\Domain\Time\BusinessDate;
use App\Modules\SharedKernel\Domain\Value\Reason;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class BackendArchitectureTest extends TestCase
{
    use RefreshDatabase;

    public function test_module_registry_loads_in_dependency_order(): void
    {
        $registry = app(ModuleRegistry::class);

        $this->assertSame(['shared', 'audit', 'catalog', 'ledger', 'fulfillment'], $registry->keys());
    }

    public function test_catalog_seeder_and_cache_invalidation(): void
    {
        $this->seed(CatalogDemoSeeder::class);

        $catalog = app(ProductCatalog::class);
        $all = $catalog->allActive();

        $this->assertCount(15, $all);
        $this->assertSame('Ủ 30ml', $catalog->findByKey('u30')?->name);
        $this->assertSame('u30', $catalog->findBySaleworkCode('FOREST_HAIR_30ML')?->key);

        // Update DB directly and confirm invalidation refreshes cached catalog
        DB::table('catalog_products')->where('key', 'u30')->update(['name' => 'Ủ 30ml (Mới)']);
        $this->assertSame('Ủ 30ml', $catalog->findByKey('u30')?->name);

        $catalog->invalidateCache();
        $this->assertSame('Ủ 30ml (Mới)', $catalog->findByKey('u30')?->name);
    }

    public function test_full_vertical_slice_submit_confirm_ledger_stock_and_audit_chain(): void
    {
        $bus = app(CommandBus::class);
        $stockQuery = app(StockQuery::class);
        $audit = app(DbAuditRecorder::class);
        $day = BusinessDate::fromString('2026-11-27');

        // Seed initial stock baseline for u30 = 100, u50 = 50
        DB::table('ledger_baselines')->insert([
            'id' => '01J00000000000000000000001',
            'code' => 'MOC-2511',
            'business_date' => '2026-11-25',
            'established_at' => now()->toDateTimeString(),
        ]);
        DB::table('ledger_baseline_lines')->insert([
            ['baseline_id' => '01J00000000000000000000001', 'product_key' => 'u30', 'units' => 100],
            ['baseline_id' => '01J00000000000000000000001', 'product_key' => 'u50', 'units' => 50],
        ]);
        $stockQuery->invalidateCache();

        $this->assertSame(100, $stockQuery->currentStock('u30'));

        // Submit Phiên 1
        $p1 = $bus->dispatch(new SubmitPrintSessionCommand(
            businessDate: $day,
            lines: [
                ['channel' => 'Shopee', 'product_key' => 'u30', 'units' => 7],
                ['channel' => 'TikTok', 'product_key' => 'u30', 'units' => 24],
                ['channel' => 'Shopee', 'product_key' => 'u50', 'units' => 8],
            ],
            totalOrders: 30,
            source: 'manual',
            actorName: 'Admin',
        ));

        $this->assertSame('2711-P1', $p1['code']);
        $this->assertSame(1, $p1['session_number']);
        $this->assertSame(2, $p1['next_session_number']);

        // Confirm Phiên 1 -> deducts stock (-31 u30, -8 u50) and invalidates stock cache
        $posted = $bus->dispatch(new ConfirmPrintSessionCommand(
            sessionId: $p1['id'],
            businessDate: $day,
            actorName: 'Admin',
        ));

        $this->assertSame(2, $posted);
        $this->assertSame(69, $stockQuery->currentStock('u30'));
        $this->assertSame(42, $stockQuery->currentStock('u50'));

        // Confirming twice is rejected
        try {
            $bus->dispatch(new ConfirmPrintSessionCommand(
                sessionId: $p1['id'],
                businessDate: $day,
                actorName: 'Admin',
            ));
            $this->fail('Expected DuplicateSource exception');
        } catch (DomainException $e) {
            $this->assertSame(SharedError::DuplicateSource, $e->errorCode);
        }

        // SHA-256 audit hash chain is completely intact
        $this->assertTrue($audit->verifyChain());
        $this->assertGreaterThanOrEqual(2, AuditEntryRecord::query()->count());
    }

    public function test_ledger_and_audit_tables_are_strictly_append_only(): void
    {
        $bus = app(CommandBus::class);
        $day = BusinessDate::fromString('2026-11-27');

        $p1 = $bus->dispatch(new SubmitPrintSessionCommand(
            businessDate: $day,
            lines: [['channel' => 'Shopee', 'product_key' => 'u30', 'units' => 5]],
        ));
        $bus->dispatch(new ConfirmPrintSessionCommand($p1['id'], $day));

        $entry = LedgerEntryRecord::query()->firstOrFail();
        $audit = AuditEntryRecord::query()->firstOrFail();

        // Eloquent guard blocks mutation
        try {
            $entry->update(['signed_units' => -999]);
            $this->fail('Expected AppendOnlyViolation on ledger Eloquent update');
        } catch (DomainException $e) {
            $this->assertSame(SharedError::AppendOnlyViolation, $e->errorCode);
        }

        try {
            $audit->delete();
            $this->fail('Expected AppendOnlyViolation on audit Eloquent delete');
        } catch (DomainException $e) {
            $this->assertSame(SharedError::AppendOnlyViolation, $e->errorCode);
        }

        // DB trigger blocks raw SQL mutation
        $this->expectException(QueryException::class);
        DB::table('ledger_entries')->where('seq', $entry->seq)->update(['signed_units' => 0]);
    }

    public function test_closed_business_day_blocks_writes_and_reason_rejects_pii(): void
    {
        $bus = app(CommandBus::class);
        $day = BusinessDate::fromString('2026-11-27');

        $bus->dispatch(new CloseBusinessDayCommand($day, 'Admin', 'Chốt cuối ngày'));

        // Normal write on closed day is rejected
        try {
            $bus->dispatch(new SubmitPrintSessionCommand(
                businessDate: $day,
                lines: [['channel' => 'Shopee', 'product_key' => 'u30', 'units' => 2]],
            ));
            $this->fail('Expected DayClosed exception');
        } catch (DomainException $e) {
            $this->assertSame(SharedError::DayClosed, $e->errorCode);
        }

        // Reason rejects phone numbers & emails (CONTRACT D-25)
        try {
            new Reason('Khách gọi 0912345678 báo bổ sung');
            $this->fail('Expected PersonalDataNotAllowed exception');
        } catch (DomainException $e) {
            $this->assertSame(SharedError::PersonalDataNotAllowed, $e->errorCode);
        }

        // Authorized after-close write with valid reason succeeds
        $after = $bus->dispatch(new SubmitPrintSessionCommand(
            businessDate: $day,
            lines: [['channel' => 'Shopee', 'product_key' => 'u30', 'units' => 2]],
            afterClose: true,
            reason: new Reason('Bổ sung đơn phát sinh sau chốt kiểm'),
        ));
        $this->assertSame('2711-P1', $after['code']);
    }

    public function test_health_and_skill_api_endpoints(): void
    {
        $this->getJson('/health/live')
            ->assertOk()
            ->assertJson(['status' => 'ok']);

        $this->getJson('/health/ready')
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('checks.database.status', 'ok')
            ->assertJsonPath('checks.cache.status', 'ok');

        // Skill API requires Bearer token
        config(['sf.security.skill_api_token' => 'test-skill-secret-token']);
        $this->postJson('/api/v1/skill/sessions', [])->assertUnauthorized();

        $token = (string) config('sf.security.skill_api_token');
        $idemKey = 'idem-'.bin2hex(random_bytes(8));
        $payload = [
            'business_date' => '2026-11-28',
            'total_orders' => 12,
            'lines' => [
                ['channel' => 'Shopee', 'product_key' => 'u50', 'units' => 10, 'slip_code' => 'EX999'],
            ],
        ];

        // 1st call with Idempotency-Key -> 201 Created
        $this->withToken($token)
            ->withHeader('Idempotency-Key', $idemKey)
            ->postJson('/api/v1/skill/sessions', $payload)
            ->assertCreated()
            ->assertJsonPath('data.code', '2811-P1')
            ->assertJsonPath('data.next_session_number', 2);

        // 2nd call with SAME key & SAME payload -> 200 Replay (no duplicate session)
        $this->withToken($token)
            ->withHeader('Idempotency-Key', $idemKey)
            ->postJson('/api/v1/skill/sessions', $payload)
            ->assertOk()
            ->assertJsonPath('replayed', true)
            ->assertJsonPath('data.code', '2811-P1');

        // 3rd call with SAME key & DIFFERENT payload -> 422 IdempotencyConflict
        $differentPayload = $payload;
        $differentPayload['lines'][0]['units'] = 99;
        $this->withToken($token)
            ->withHeader('Idempotency-Key', $idemKey)
            ->postJson('/api/v1/skill/sessions', $differentPayload)
            ->assertUnprocessable()
            ->assertJsonPath('error', SharedError::IdempotencyConflict->value());
    }

    public function test_edge_cases_duplicate_lines_merge_invalid_inputs_and_date_mismatch(): void
    {
        $bus = app(CommandBus::class);
        $day = BusinessDate::fromString('2026-11-27');

        // Duplicate (channel, product_key) rows merge cleanly without UNIQUE collision
        $p1 = $bus->dispatch(new SubmitPrintSessionCommand(
            businessDate: $day,
            lines: [
                ['channel' => 'TikTok', 'product_key' => 'u30', 'units' => 5, 'slip_code' => 'EX1'],
                ['channel' => 'TikTok', 'product_key' => 'u30', 'units' => 19, 'slip_code' => 'EX2'],
                ['channel' => 'TikTok', 'product_key' => 'u50', 'units' => 0], // ignored cleanly
            ],
        ));
        $this->assertSame(24, $p1['total_units']);
        $this->assertSame(1, DB::table('fulfillment_session_lines')->where('session_id', $p1['id'])->count());
        $this->assertSame('EX1,EX2', DB::table('fulfillment_session_lines')->where('session_id', $p1['id'])->value('slip_code'));

        // Negative units rejected by Units VO
        try {
            $bus->dispatch(new SubmitPrintSessionCommand(
                businessDate: $day,
                lines: [['channel' => 'Shopee', 'product_key' => 'u30', 'units' => -5]],
            ));
            $this->fail('Expected ValidationFailed on negative units');
        } catch (DomainException $e) {
            $this->assertSame(SharedError::ValidationFailed, $e->errorCode);
        }

        // Mismatched business date on confirm rejected
        try {
            $bus->dispatch(new ConfirmPrintSessionCommand(
                sessionId: $p1['id'],
                businessDate: BusinessDate::fromString('2026-11-28'),
            ));
            $this->fail('Expected ValidationFailed on date mismatch');
        } catch (DomainException $e) {
            $this->assertSame(SharedError::ValidationFailed, $e->errorCode);
        }
    }

    public function test_create_admin_artisan_command_validates_and_audits(): void
    {
        $this->artisan('sf:admin:create', [
            '--name' => 'Bad Admin',
            '--email' => 'not-an-email',
            '--password' => '12345678',
        ])->assertFailed();

        $this->artisan('sf:admin:create', [
            '--name' => 'Short Pass',
            '--email' => 'admin2@stockforest.local',
            '--password' => '123',
        ])->assertFailed();

        $this->artisan('sf:admin:create', [
            '--name' => 'Admin Test',
            '--email' => 'admin2@stockforest.local',
            '--password' => 'StrongPass@2026',
        ])->assertSuccessful();

        $this->assertDatabaseHas('users', ['email' => 'admin2@stockforest.local']);
        $this->assertTrue(app(DbAuditRecorder::class)->verifyChain());
    }
}
