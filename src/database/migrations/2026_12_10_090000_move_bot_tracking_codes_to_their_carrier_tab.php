<?php

use App\Models\OpsWarehouseState;
use App\Support\Kho\KhoTam;
use App\Support\Kho\VanDonKho;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Bot gửi mọi mã Shopee với hãng SHOPEE EX, kể cả mã hoả tốc gửi riêng, nên các mã đó đang nằm ở tab SHOPEE EX.
 * Chuyển mã bot đã gửi sang đúng tab: nhãn phiên "Hỏa tốc" vào Hoả tốc, mã có định dạng GHN / J&T / BEST vào hãng đó.
 * Mã dán tay và mã khai tay giữ nguyên.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ops_warehouse_states')) {
            return;
        }

        DB::transaction(function (): void {
            $dong = OpsWarehouseState::query()->lockForUpdate()->find(KhoTam::KHOA);
            $kho = $dong?->payload;

            if (! is_array($kho) || ! is_array($kho['van_don'] ?? null)) {
                return;
            }

            $doi = 0;

            foreach ($kho['van_don'] as $ma => $d) {
                if (! is_array($d) || ($d['nguon'] ?? null) !== 'skill' || ($d['don_vi'] ?? null) !== 'spx') {
                    continue;
                }

                $donVi = VanDonKho::donViMaBot((string) $ma, 'spx', $d['phien'] ?? null);

                if ($donVi !== 'spx') {
                    $kho['van_don'][$ma]['don_vi'] = $donVi;
                    $doi++;
                }
            }

            if ($doi > 0) {
                $dong->forceFill(['payload' => $kho])->save();
            }
        });

        KhoTam::quenBanDoc();
    }

    /** Không đưa mã về lại tab SHOPEE EX: đó là chỗ sai cũ. */
    public function down(): void {}
};
