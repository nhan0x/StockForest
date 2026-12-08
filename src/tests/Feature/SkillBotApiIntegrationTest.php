<?php

namespace Tests\Feature;

use App\Filament\Pages\PhienInDon;
use App\Filament\Pages\VanDon;
use App\Models\OpsPrintDayState;
use App\Modules\Catalog\Database\Seeders\CatalogDemoSeeder;
use App\Modules\Catalog\Infrastructure\Persistence\GiftRule\GiftRuleRecord;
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

        // Kiểm tra hiện ngay ở Phiên in đơn (không gửi items từng đơn -> không báo thiếu quà ảo theo tổng phiên)
        $lichSu = PhienInDon::lichSuPhien();
        $this->assertCount(1, $lichSu);
        $this->assertSame(20, $lichSu[0]['so_sp']);
        $this->assertSame(4, $lichSu[0]['theo_san_pham']['u50']['Shopee']);
        $this->assertSame(6, $lichSu[0]['theo_san_pham']['u30']['TikTok']);
        $this->assertSame('du_qua', $lichSu[0]['kiem_tra_qua']['trang_thai']);
        $this->assertSame([], $lichSu[0]['kiem_tra_qua']['canh_bao']);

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

    public function test_bot_gui_san_pham_tung_don_thi_web_loc_ra_don_nghi_thieu_qua(): void
    {
        $today = now('Asia/Ho_Chi_Minh')->toDateString();

        $res = $this->withToken('test-bot-secret-token')
            ->postJson('/api/v1/skill/sessions', [
                'business_date' => $today,
                'total_orders' => 3,
                'lines' => [
                    ['channel' => 'Shopee', 'product_key' => 'u50', 'units' => 2],
                    ['channel' => 'Shopee', 'product_key' => 'x40', 'units' => 1],
                    ['channel' => 'TikTok', 'product_key' => 'u30', 'units' => 1],
                ],
                'tracking_codes' => [
                    // Đơn thiếu quà: mua Ủ 50ml nhưng không có Xịt 40ml
                    ['code' => 'spxvn000000001c', 'carrier' => 'spx', 'order_code' => '251207ABC001',
                        'items' => [['product_key' => 'u50', 'units' => 1]]],
                    // Đơn đủ quà
                    ['code' => 'SPXVN000000002C', 'carrier' => 'spx', 'order_code' => '251207ABC002',
                        'items' => [['product_key' => 'u50', 'units' => 1], ['product_key' => 'x40', 'units' => 1]]],
                    // Đơn không gửi sản phẩm → bỏ qua, không kết luận
                    ['code' => '862800000003', 'carrier' => 'jt'],
                ],
            ])
            ->assertCreated();

        $res->assertJsonCount(1, 'data.gift_missing_orders');
        $res->assertJsonPath('data.gift_missing_orders.0.ma_don', '251207ABC001');

        $phien = PhienInDon::lichSuPhien()[0];
        $this->assertSame('cho_kiem_tra', $phien['kiem_tra_qua']['trang_thai']);
        $don = $phien['kiem_tra_qua']['don_nghi_thieu'];
        $this->assertCount(1, $don);
        $this->assertSame('SPXVN000000001C', $don[0]['ma_van_don']);
        $this->assertSame('Shopee', $don[0]['kenh']);
        $this->assertStringContainsString('×1', $don[0]['thieu']);
    }

    public function test_rule_mua_2_u50_tang_goi_xa_100ml_bo_qua_don_mua_le_va_don_chi_mua_goi_xa(): void
    {
        GiftRuleRecord::query()->delete();
        GiftRuleRecord::query()->create([
            'campaign_period' => '07/12',
            'main_product_key' => 'u50',
            'min_buy_qty' => 2,
            'gift_items' => [
                ['san_pham' => 'g100', 'so_luong' => 1],
                ['san_pham' => 'x100', 'so_luong' => 1],
            ],
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $today = now('Asia/Ho_Chi_Minh')->toDateString();

        $res = $this->withToken('test-bot-secret-token')
            ->postJson('/api/v1/skill/sessions', [
                'business_date' => $today,
                'total_orders' => 4,
                'lines' => [
                    ['channel' => 'Shopee', 'product_key' => 'u50', 'units' => 5],
                    ['channel' => 'Shopee', 'product_key' => 'g100', 'units' => 2],
                    ['channel' => 'Shopee', 'product_key' => 'x100', 'units' => 2],
                ],
                'tracking_codes' => [
                    // Đơn chỉ mua Cặp Gội Xả 100ml (không mua Ủ 50ml) -> KHÔNG thuộc rule, bỏ qua
                    ['code' => 'SPXVN06242748936C', 'carrier' => 'spx', 'order_code' => '26120782SNVQ6J',
                        'items' => [['product_key' => 'g100', 'units' => 1], ['product_key' => 'x100', 'units' => 1]]],
                    // Đơn mua lẻ 1 Ủ 50ml -> chưa đủ 2 Ủ 50ml, bỏ qua
                    ['code' => 'SPXVN000000010C', 'carrier' => 'spx', 'order_code' => 'DON-1-U50',
                        'items' => [['product_key' => 'u50', 'units' => 1]]],
                    // Đơn mua 2 Ủ 50ml ĐỦ quà -> bỏ qua
                    ['code' => 'SPXVN000000011C', 'carrier' => 'spx', 'order_code' => 'DON-2-U50-OK',
                        'items' => [['product_key' => 'u50', 'units' => 2], ['product_key' => 'g100', 'units' => 1], ['product_key' => 'x100', 'units' => 1]]],
                    // Đơn mua 2 Ủ 50ml THIẾU quà -> phải bị lọc ra
                    ['code' => 'SPXVN000000012C', 'carrier' => 'spx', 'order_code' => 'DON-2-U50-THIEU',
                        'items' => [['product_key' => 'u50', 'units' => 2]]],
                ],
            ])
            ->assertCreated();

        $res->assertJsonCount(1, 'data.gift_missing_orders');
        $res->assertJsonPath('data.gift_missing_orders.0.ma_don', 'DON-2-U50-THIEU');
        $res->assertJsonPath('data.gift_missing_orders.0.ma_van_don', 'SPXVN000000012C');
        $res->assertJsonPath('data.gift_warnings', []);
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

    public function test_bot_gui_phien_se_gop_luon_san_pham_nhap_tay_va_ngoai_file_cua_phien_dang_mo(): void
    {
        $today = now('Asia/Ho_Chi_Minh')->toDateString();

        // Giả lập đang ở Phiên 7 và nhân viên đã nhập tay đơn ngoài sàn vào Phiên 7 (chưa bấm nộp)
        OpsPrintDayState::query()->updateOrCreate(
            ['business_date' => $today],
            [
                'current_session_no' => 7,
                'is_new_day_reset' => true,
                'draft_manual_entries' => [],
                'pending_extra_items' => [[
                    'san_pham' => 'x40',
                    'so_luong' => 1,
                    'ly_do' => 'Đơn ngoài sàn',
                    'ma_van_don' => null,
                    'luc' => '15:10',
                ]],
                'submitted_sessions' => [],
                'confirmed_export_slip' => null,
            ],
        );

        PhienInDon::capNhatSoLuongThuCong('u50', 'Shopee', 2);
        PhienInDon::capNhatSoLuongThuCong('u30', 'TikTok', 1);

        // Sau đó Bot in đơn chạy và gửi 1 đơn in cho cùng phiên
        $res = $this->withToken('test-bot-secret-token')
            ->postJson('/api/v1/skill/sessions', [
                'business_date' => $today,
                'total_orders' => 1,
                'actor_name' => 'Bot In Đơn Telegram',
                'lines' => [
                    ['channel' => 'Shopee', 'product_key' => 'u50', 'units' => 1],
                    ['channel' => 'TikTok', 'product_key' => 'g100', 'units' => 2],
                ],
                'tracking_codes' => [
                    ['code' => 'SPXVN777777771C', 'carrier' => 'spx', 'channel' => 'Shopee'],
                ],
            ])
            ->assertCreated();

        $res->assertJsonPath('data.ops_session_no', 7);
        $res->assertJsonPath('data.ops_total_units', 6); // 3 nhập tay + 3 từ bot
        $res->assertJsonPath('data.ops_merged_manual_units', 3);
        $res->assertJsonPath('data.total_units', 6); // fulfillment_print_sessions cũng gộp đủ 6 SP

        // Phiên 7 đã tự động nộp vào Lịch sử phiên với đầy đủ cả nhập tay + bot
        $lichSu = PhienInDon::lichSuPhien();
        $this->assertCount(1, $lichSu);
        $this->assertSame(7, $lichSu[0]['so_phien']);
        $this->assertSame('Bot Telegram + Ghi tay', $lichSu[0]['nguon']);
        $this->assertSame(6, $lichSu[0]['so_sp']);
        $this->assertSame(3, $lichSu[0]['theo_san_pham']['u50']['Shopee']); // 2 nhập tay + 1 bot
        $this->assertSame(1, $lichSu[0]['theo_san_pham']['u30']['TikTok']); // 1 nhập tay
        $this->assertSame(2, $lichSu[0]['theo_san_pham']['g100']['TikTok']); // 2 bot
        $this->assertCount(1, $lichSu[0]['kiem_tra_qua']['bo_sung']);
        $this->assertSame('da_bo_sung', $lichSu[0]['kiem_tra_qua']['trang_thai']);

        // Tự động chuyển sang Phiên 8 và xoá sạch nháp (không bị để sót hay phải bấm nộp thủ công)
        $this->assertSame(8, PhienInDon::soPhienHienTai());
        $this->assertFalse(PhienInDon::daNhapTay());
        $this->assertSame([], PhienInDon::ngoaiFilePending());
        $this->assertSame([], PhienInDon::thongTinPhieuPhienHienTai());
    }
}
