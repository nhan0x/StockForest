<?php

namespace Tests\Feature;

use App\Filament\Pages\PhienInDon;
use App\Filament\Pages\VanDon;
use App\Modules\Catalog\Database\Seeders\CatalogDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SkillBotApiIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('sf.security.skill_api_token', 'test-bot-secret-token');
        (new CatalogDemoSeeder)->run();
    }

    public function test_catalog_endpoint_tra_ve_san_pham_combo_va_qua_tang(): void
    {
        $this->getJson('/api/v1/skill/catalog')->assertUnauthorized();

        $this->withToken('test-bot-secret-token')
            ->getJson('/api/v1/skill/catalog')
            ->assertOk()
            ->assertJsonStructure([
                'data' => ['products', 'combos', 'gift_rules'],
            ]);
    }

    public function test_bot_gui_phien_in_va_van_don_hien_ngay_tren_web(): void
    {
        $today = now('Asia/Ho_Chi_Minh')->toDateString();

        $payload = [
            'business_date' => $today,
            'total_orders' => 12,
            'actor_name' => 'Bot In Đơn Telegram',
            'lines' => [
                ['channel' => 'Shopee', 'product_key' => 'u50', 'units' => 4],
                ['channel' => 'TikTok', 'product_key' => 'u30', 'units' => 6],
                ['channel' => 'TikTok', 'product_key' => 'x40', 'units' => 10],
            ],
            'tracking_codes' => [
                ['code' => 'SPXVN998877661C', 'carrier' => 'spx', 'channel' => 'Shopee'],
                ['code' => '862899887766', 'carrier' => 'jt', 'channel' => 'TikTok'],
            ],
        ];

        $res = $this->withToken('test-bot-secret-token')
            ->withHeader('Idempotency-Key', 'bot-test-run-001')
            ->postJson('/api/v1/skill/sessions', $payload)
            ->assertCreated();

        $res->assertJsonPath('data.ops_session_no', 1);
        $res->assertJsonPath('data.ops_total_units', 20);
        $res->assertJsonPath('data.tracking_added', 2);
        $res->assertJsonPath('data.tracking_skipped', 0);

        // Kiểm tra hiện ngay ở Phiên in đơn
        $lichSu = PhienInDon::lichSuPhien();
        $this->assertCount(1, $lichSu);
        $this->assertSame(20, $lichSu[0]['so_sp']);
        $this->assertSame(4, $lichSu[0]['theo_san_pham']['u50']['Shopee']);
        $this->assertSame(6, $lichSu[0]['theo_san_pham']['u30']['TikTok']);

        // Kiểm tra hiện ngay ở Vận đơn
        $vanDon = VanDon::danhSachTheoNgay($today);
        $this->assertArrayHasKey('SPXVN998877661C', $vanDon);
        $this->assertArrayHasKey('862899887766', $vanDon);

        // Gửi trùng cùng Idempotency-Key -> replay 200, không nhân đôi phiên
        $this->withToken('test-bot-secret-token')
            ->withHeader('Idempotency-Key', 'bot-test-run-001')
            ->postJson('/api/v1/skill/sessions', $payload)
            ->assertOk()
            ->assertJsonPath('replayed', true);

        $this->assertCount(1, PhienInDon::lichSuPhien());
    }

    public function test_bot_gui_van_don_hoa_toc(): void
    {
        $today = now('Asia/Ho_Chi_Minh')->toDateString();

        $this->withToken('test-bot-secret-token')
            ->postJson('/api/v1/skill/trackings', [
                'business_date' => $today,
                'session_label' => 'Hỏa tốc',
                'tracking_codes' => [
                    ['code' => 'SPXVN112233445C', 'carrier' => 'spx', 'channel' => 'Shopee'],
                ],
            ])
            ->assertCreated()
            ->assertJsonPath('data.added', 1);

        $this->assertArrayHasKey('SPXVN112233445C', VanDon::danhSachTheoNgay($today));
    }
}
