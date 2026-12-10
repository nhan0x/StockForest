<?php

use App\Support\Kho\DanhMuc;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Trang Nhập · Xuất · Tồn chép y sheet QUẢN KHO (tab XUẤT, Nhập, Master, Gui VN).
 *
 * - ops_quan_kho_rows: dòng tab XUẤT và Nhập (nhập từ sheet hoặc gõ trên web). Dòng XUẤT tự động từ Phiên in đơn
 *   không lưu ở đây, tính lúc xem.
 * - ops_quan_kho_master: dòng tab Master (barcode, tên, Phong reset, Kiểm kê, mã Salework). Cột tồn tính lúc xem.
 * - ops_quan_kho_gui_vn: dòng tab Gui VN (hàng gửi từ VN, check khi đã nhận đủ).
 * - ops_quan_kho_imports: mỗi lần nhập sheet; ngày chốt của lần mới nhất là ngày cuối sheet còn ghi XUẤT. styles giữ kiểu
 *   dòng tiêu đề và kiểu chung của dòng từng tab; style của dòng XUẤT / Nhập chỉ giữ ô khác kiểu chung (ô tô vàng...).
 *
 * Phiếu nhập / xuất khác đã ghi trên trang cũ được chuyển thành dòng Nhập / XUẤT gõ trên web.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ops_quan_kho_rows', function (Blueprint $table): void {
            $table->id();
            $table->string('tab', 8);
            $table->string('barcode', 64)->default('');
            $table->integer('quantity')->nullable();
            $table->string('occurred_at', 19)->nullable();
            $table->text('note')->nullable();
            $table->string('source', 8);
            $table->unsignedInteger('sheet_row')->nullable();
            $table->json('style')->nullable();
            $table->string('created_by', 120)->nullable();
            $table->timestamps();
            $table->index(['tab', 'source', 'sheet_row']);
        });

        Schema::create('ops_quan_kho_master', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('position');
            $table->string('barcode', 64)->default('');
            $table->string('name', 255)->default('');
            $table->text('reset_note')->nullable();
            $table->text('check_note')->nullable();
            $table->text('salework')->nullable();
            $table->json('style')->nullable();
            $table->string('source', 8);
            $table->timestamps();
            $table->index('position');
        });

        Schema::create('ops_quan_kho_gui_vn', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('position');
            $table->string('barcode', 64)->default('');
            $table->string('name', 255)->default('');
            $table->integer('quantity')->nullable();
            $table->text('box_note')->nullable();
            $table->boolean('checked')->default(false);
            $table->text('actual_note')->nullable();
            $table->json('style')->nullable();
            $table->string('source', 8);
            $table->timestamps();
            $table->index('position');
        });

        Schema::create('ops_quan_kho_imports', function (Blueprint $table): void {
            $table->id();
            $table->string('file_name', 255);
            $table->string('cutoff_date', 10);
            $table->json('counts');
            $table->json('styles')->nullable();
            $table->string('imported_by', 120);
            $table->timestamps();
        });

        $this->chuyenPhieuCu();
    }

    /** Phiếu ghi tay của trang cũ thành dòng gõ trên web, giữ ngày, giờ ghi và người ghi. */
    private function chuyenPhieuCu(): void
    {
        if (! Schema::hasTable('ops_stock_movements')) {
            return;
        }

        $phieu = DB::table('ops_stock_movements')->whereNull('deleted_at')->orderBy('id')->get();

        if ($phieu->isEmpty()) {
            return;
        }

        $loai = [
            'hang_moi_ve' => 'Hàng mới về', 'bom_huy_hoan' => 'Bom · Huỷ · Hoàn',
            'gui_shopee' => 'Gửi kho Shopee', 'mau' => 'Mẫu · KOC · live', 'hong' => 'Hỏng · đổ vỡ', 'khac' => 'Khác',
        ];
        $bayGio = now();

        foreach ($phieu as $p) {
            $gio = $p->created_at === null ? '00:00:00' : Carbon::parse($p->created_at)->format('H:i:s');

            DB::table('ops_quan_kho_rows')->insert([
                'tab' => $p->direction === 'xuat' ? 'xuat' : 'nhap',
                'barcode' => (string) (DanhMuc::tim((string) $p->product_key)['barcode'] ?? $p->product_key),
                'quantity' => (int) $p->quantity,
                'occurred_at' => $p->business_date.' '.$gio,
                'note' => mb_substr(trim(($loai[$p->kind] ?? $p->kind).($p->note ? ' · '.$p->note : '')), 0, 1000),
                'source' => 'web',
                'created_by' => $p->created_by,
                'created_at' => $bayGio,
                'updated_at' => $bayGio,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ops_quan_kho_imports');
        Schema::dropIfExists('ops_quan_kho_gui_vn');
        Schema::dropIfExists('ops_quan_kho_master');
        Schema::dropIfExists('ops_quan_kho_rows');
    }
};
