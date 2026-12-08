<?php

namespace Tests;

use App\Support\Kho\KhoTam;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Bản kho đã đọc là biến tĩnh, sống qua các test trong cùng tiến trình: xoá để test sau không thấy dữ liệu test trước.
        KhoTam::quenBanDoc();
    }
}
