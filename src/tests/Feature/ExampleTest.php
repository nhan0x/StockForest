<?php

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    /** Trang gốc chuyển thẳng vào khu quản trị. */
    public function test_trang_goc_chuyen_vao_admin(): void
    {
        $this->get('/')->assertRedirect('/admin');
    }
}
