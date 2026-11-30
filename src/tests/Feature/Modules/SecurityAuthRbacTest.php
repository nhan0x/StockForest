<?php

namespace Tests\Feature\Modules;

use App\Models\User;
use App\Modules\Audit\Infrastructure\Persistence\Trail\DbAuditRecorder;
use App\Support\VaiTro;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

final class SecurityAuthRbacTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login_and_demo_role_route_is_removed(): void
    {
        $this->get('/admin/phien-in-don')->assertRedirect('/admin/login');
        $this->get('/admin/tai-khoan')->assertRedirect('/admin/login');
        $this->get('/vai-tro/admin')->assertNotFound();

        $this->get('/admin/login')
            ->assertOk()
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    }

    public function test_rbac_enforces_admin_vs_staff_permissions(): void
    {
        $admin = User::factory()->create([
            'name' => 'Admin Real',
            'role' => VaiTro::ADMIN,
            'is_active' => true,
        ]);

        $staff = User::factory()->create([
            'name' => 'Staff Real',
            'role' => VaiTro::NHAN_VIEN,
            'is_active' => true,
        ]);

        // Admin accesses everything and never sees Demo Mode
        $this->actingAs($admin)
            ->get('/admin/phien-in-don')
            ->assertOk()
            ->assertDontSee('Chế độ demo')
            ->assertSee('Admin Real');

        $this->actingAs($admin)->get('/admin/tai-khoan')->assertOk();
        $this->actingAs($admin)->get('/admin/san-pham')->assertOk();
        $this->actingAs($admin)->get('/admin/dem-kho')->assertNotFound();
        $this->actingAs($admin)->get('/admin/bang-chenh')->assertNotFound();
        $this->actingAs($admin)->get('/admin/so-kho')->assertNotFound();
        $this->actingAs($admin)->get('/admin/duyet-dieu-chinh')->assertNotFound();

        // Staff can access operational pages but is strictly forbidden from Admin pages
        $this->actingAs($staff)->get('/admin/phien-in-don')->assertOk();
        $this->actingAs($staff)->get('/admin/san-pham')->assertForbidden();
        $this->actingAs($staff)->get('/admin/tai-khoan')->assertForbidden();
    }

    public function test_locked_or_inactive_user_is_immediately_logged_out(): void
    {
        $user = User::factory()->create([
            'role' => VaiTro::ADMIN,
            'is_active' => true,
            'locked_at' => now(),
        ]);

        $this->actingAs($user)
            ->get('/admin/phien-in-don')
            ->assertRedirect('/admin/login');

        $this->assertGuest();
    }

    public function test_sync_env_admin_command_creates_and_updates_admin_from_env(): void
    {
        config([
            'sf.admin.name' => 'Boss StockForest',
            'sf.admin.email' => 'boss@stockforest.vn',
            'sf.admin.password' => 'SuperSecret@2026',
        ]);

        $this->artisan('sf:admin:sync')->assertSuccessful();

        $user = User::query()->where('email', 'boss@stockforest.vn')->firstOrFail();
        $this->assertSame('Boss StockForest', $user->name);
        $this->assertSame(VaiTro::ADMIN, $user->role);
        $this->assertTrue($user->is_active);
        $this->assertTrue(Hash::check('SuperSecret@2026', $user->password));
        $this->assertTrue(app(DbAuditRecorder::class)->verifyChain());
    }
}
