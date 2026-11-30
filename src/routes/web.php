<?php

use App\Support\VaiTro;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/admin');

// Chỉ dùng để xem thử bản phác thảo: đổi vai trò đang xem.
Route::get('/vai-tro/{vaiTro}', function (string $vaiTro) {
    session(['vai_tro' => $vaiTro]);

    return redirect('/admin');
})->whereIn('vaiTro', [VaiTro::ADMIN, VaiTro::NHAN_VIEN]);
