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

        // Kiểm tra hiện ngay ở Phiên in đơn
        $lichSu = PhienInDon::lichSuPhien();
        $this->assertCount(1, $lichSu);
        $this->assertSame(20, $lichSu[0]['so_sp']);
        $this->assertSame(4, $lichSu[0]['theo_san_pham']['u50']['Shopee']);
        $this->assertSame(6, $lichSu[0]['theo_san_pham']['u30']['TikTok']);
        $this->assertSame('du_qua', $lichSu[0]['kiem_tra_qua']['trang_thai']);
        $this->assertArrayNotHasKey('canh_bao', $lichSu[0]['kiem_tra_qua']);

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

    public function test_bot_gui_san_pham_tung_don_thi_web_khong_loc_va_khong_gan_co_thieu_qua(): void
    {
        GiftRuleRecord::query()->delete();
        GiftRuleRecord::query()->create([
            'campaign_period' => '07/12',
            'main_product_key' => 'u50',
            'min_buy_qty' => 1,
            'gift_items' => [['san_pham' => 'x40', 'so_luong' => 1]],
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $today = now('Asia/Ho_Chi_Minh')->toDateString();

        $res = $this->withToken('test-bot-secret-token')
            ->postJson('/api/v1/skill/sessions', [
                'business_date' => $today,
                'total_orders' => 2,
                'lines' => [
                    ['channel' => 'Shopee', 'product_key' => 'u50', 'units' => 2],
                    ['channel' => 'Shopee', 'product_key' => 'x40', 'units' => 1],
                ],
                'tracking_codes' => [
                    // Đơn mua Ủ 50ml nhưng không có Xịt 40ml: trước đây bị lọc là nghi thiếu quà, nay bỏ qua
                    ['code' => 'spxvn000000001c', 'carrier' => 'spx', 'order_code' => '251207ABC001',
                        'items' => [['product_key' => 'u50', 'units' => 1]]],
                    ['code' => 'SPXVN000000002C', 'carrier' => 'spx', 'order_code' => '251207ABC002',
                        'items' => [['product_key' => 'u50', 'units' => 1], ['product_key' => 'x40', 'units' => 1]]],
                ],
            ])
            ->assertCreated();

        $res->assertJsonMissingPath('data.gift_missing_orders');
        $res->assertJsonMissingPath('data.gift_warnings');
        $res->assertJsonPath('data.tracking_added', 2);

        $phien = PhienInDon::lichSuPhien()[0];
        $this->assertSame('du_qua', $phien['kiem_tra_qua']['trang_thai']);
        $this->assertArrayNotHasKey('don_nghi_thieu', $phien['kiem_tra_qua']);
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

    public function test_don_hoa_toc_kem_so_sp_thi_cong_vao_cot_ht_mot_lan(): void
    {
        $today = now('Asia/Ho_Chi_Minh')->toDateString();
        PhienInDon::capNhatCotPhuThuCong('u50', 'ht', 2);

        $payload = [
            'business_date' => $today,
            'session_label' => 'Hỏa tốc',
            'tracking_codes' => [
                [
                    'code' => 'vn2637504975379',
                    'carrier' => 'spx',
                    'channel' => 'Shopee',
                    'order_code' => '261210H0VAMS2E',
                    'lines' => [['product_key' => 'u30', 'units' => 1], ['product_key' => 'u50', 'units' => 1]],
                ],
                [
                    'code' => 'VN2637504975380',
                    'carrier' => 'spx',
                    'channel' => 'Shopee',
                    'lines' => [['product_key' => 'u30', 'units' => 2], ['product_key' => 'khong_co', 'units' => 1]],
                ],
            ],
        ];

        $this->withToken('test-bot-secret-token')
            ->postJson('/api/v1/skill/trackings', $payload)
            ->assertCreated()
            ->assertJsonPath('data.added', 2)
            ->assertJsonPath('data.ht_units', 4)
            ->assertJsonPath('data.ht_unknown_products', ['khong_co' => 1]);

        // Số nhân viên đã gõ ở cột HT được giữ, số bot gửi cộng thêm vào.
        $this->assertSame(['u50' => ['ht' => 3], 'u30' => ['ht' => 3]], PhienInDon::cotPhuNgay());
        $this->assertArrayHasKey('VN2637504975379', VanDon::danhSachTheoNgay($today));

        // Bot gửi lại cùng mã: không cộng trùng.
        $this->withToken('test-bot-secret-token')
            ->postJson('/api/v1/skill/trackings', $payload)
            ->assertCreated()
            ->assertJsonPath('data.added', 0)
            ->assertJsonPath('data.skipped', 2)
            ->assertJsonPath('data.ht_units', 0);

        $this->assertSame(['u50' => ['ht' => 3], 'u30' => ['ht' => 3]], PhienInDon::cotPhuNgay());
    }

    public function test_don_hoa_toc_tiktok_vao_tab_va_cot_ht_tiktok_rieng(): void
    {
        $today = now('Asia/Ho_Chi_Minh')->toDateString();

        $payload = [
            'business_date' => $today,
            'session_label' => 'Hỏa tốc TikTok',
            'tracking_codes' => [
                [
                    'code' => '26827VRR',
                    'carrier' => 'hoa-toc-tiktok',
                    'channel' => 'TikTok',
                    'order_code' => '588097497754797071',
                    'lines' => [['product_key' => 'u50', 'units' => 1]],
                ],
            ],
        ];

        $this->withToken('test-bot-secret-token')
            ->postJson('/api/v1/skill/trackings', $payload)
            ->assertCreated()
            ->assertJsonPath('data.added', 1)
            ->assertJsonPath('data.ht_units', 1);

        $this->assertSame(['u50' => ['ht_tiktok' => 1]], PhienInDon::cotPhuNgay());

        $vanDon = VanDon::danhSachTheoNgay($today);
        $this->assertArrayHasKey('26827VRR', $vanDon);
        $this->assertSame('hoa-toc-tiktok', $vanDon['26827VRR']['khoa_don_vi']);
        $this->assertSame('Hoả tốc TikTok', $vanDon['26827VRR']['don_vi']);
        $this->assertSame('TikTok', $vanDon['26827VRR']['kenh']);
        $this->assertSame('Hỏa tốc TikTok', $vanDon['26827VRR']['phien']);
    }

    public function test_bot_gui_phien_se_gop_luon_san_pham_nhap_tay_va_ngoai_file_ton_cua_phien_dang_mo(): void
    {
        $today = now('Asia/Ho_Chi_Minh')->toDateString();

        // Giả lập đang ở Phiên 7, còn 1 dòng ngoài file tồn từ trước khi chức năng thêm quà ngoài file được gỡ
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
        $state = OpsPrintDayState::query()->where('business_date', $today)->firstOrFail();
        $this->assertSame([], $state->draft_manual_entries);
        $this->assertSame([], $state->pending_extra_items);
        $this->assertSame([], PhienInDon::thongTinPhieuPhienHienTai());
    }
}
