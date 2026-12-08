<?php

use App\Support\Kho\BomHuy;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Các dòng của màn Bắn đơn hoàn, y như tab Bom-Hủy của sheet ĐƠN HÀNG: mỗi lần bắn một dòng. Dòng nhập từ sheet giữ chữ gốc
 * của từng ô (giờ, MÃ2, ĐƠN VỊ, các cột E–H) và số dòng trên sheet. Chép luôn các lần bắn đã có trên web (kiện có giờ bắn).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ops_bom_huy_rows')) {
            return;
        }

        Schema::create('ops_bom_huy_rows', function (Blueprint $table): void {
            $table->id();
            $table->string('ma', 200);
            $table->string('ma_chuan', 200)->index();
            $table->dateTime('luc')->nullable();
            $table->string('gio_hien', 60)->nullable();
            $table->string('ma2', 20)->nullable();
            $table->string('don_vi', 60)->nullable();
            $table->text('cot_khac')->nullable();
            $table->string('nguon', 10);
            $table->unsignedInteger('dong_sheet')->nullable();
            $table->string('nguoi', 60)->nullable();
            $table->timestamps();
        });

        $this->chepLanBanCu();
    }

    public function down(): void
    {
        Schema::dropIfExists('ops_bom_huy_rows');
    }

    /** Kiện bắn ở tab Bắn đơn hoàn (có ban_luc) và các lần bắn trùng của chúng thành dòng, theo giờ bắn. */
    private function chepLanBanCu(): void
    {
        if (! Schema::hasTable('ops_warehouse_states')) {
            return;
        }

        $kho = json_decode((string) DB::table('ops_warehouse_states')->where('state_key', 'sf')->value('payload'), true);
        $dong = [];

        foreach (is_array($kho) ? ($kho['kien'] ?? []) : [] as $k) {
            if (($k['trang_thai'] ?? null) === 'bo' || empty($k['ban_luc'])) {
                continue;
            }

            $dong[] = [$k['ma'], $k['ban_luc'], $k['nguoi_nhan'] ?? null];

            foreach ($k['ban_trung'] ?? [] as $t) {
                $dong[] = [$k['ma'], $t['luc'], $t['nguoi'] ?? null];
            }
        }

        usort($dong, fn (array $a, array $b): int => strcmp($a[1], $b[1]));
        $bayGio = now();

        foreach (array_chunk($dong, 500) as $phan) {
            DB::table('ops_bom_huy_rows')->insert(array_map(fn (array $d): array => [
                'ma' => $d[0], 'ma_chuan' => mb_strtoupper(trim($d[0])), 'luc' => $d[1], 'gio_hien' => null,
                'ma2' => mb_substr(trim($d[0]), 0, 2), 'don_vi' => BomHuy::donVi($d[0]), 'cot_khac' => null,
                'nguon' => 'web', 'dong_sheet' => null, 'nguoi' => $d[2],
                'created_at' => $bayGio, 'updated_at' => $bayGio,
            ], $phan));
        }
    }
};
