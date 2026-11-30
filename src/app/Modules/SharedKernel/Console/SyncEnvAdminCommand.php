<?php

namespace App\Modules\SharedKernel\Console;

use App\Models\User;
use App\Modules\SharedKernel\Application\Port\AuditRecord;
use App\Modules\SharedKernel\Application\Port\AuditRecorder;
use App\Support\VaiTro;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

/**
 * Đồng bộ tài khoản Admin từ biến môi trường trong .env (SF_ADMIN_NAME, SF_ADMIN_EMAIL, SF_ADMIN_PASSWORD).
 */
final class SyncEnvAdminCommand extends Command
{
    protected $signature = 'sf:admin:sync';

    protected $description = 'Đồng bộ tài khoản Admin từ cấu hình SF_ADMIN_* trong file .env';

    public function handle(AuditRecorder $audit): int
    {
        $name = trim((string) config('sf.admin.name', 'Admin StockForest'));
        $email = strtolower(trim((string) config('sf.admin.email', '')));
        $password = (string) config('sf.admin.password', '');

        if ($email === '' || $password === '') {
            $this->warn('Chưa cấu hình SF_ADMIN_EMAIL hoặc SF_ADMIN_PASSWORD trong .env — bỏ qua đồng bộ Admin.');

            return self::SUCCESS;
        }

        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error("SF_ADMIN_EMAIL không hợp lệ: {$email}");

            return self::FAILURE;
        }

        if (strlen($password) < 8) {
            $this->error('SF_ADMIN_PASSWORD phải có ít nhất 8 ký tự.');

            return self::FAILURE;
        }

        $user = User::query()->updateOrCreate(
            ['email' => $email],
            [
                'name' => $name !== '' ? $name : 'Admin StockForest',
                'password' => Hash::make($password),
                'role' => VaiTro::ADMIN,
                'is_active' => true,
                'locked_at' => null,
            ]
        );

        $audit->record(new AuditRecord(
            module: 'identity',
            action: 'sync_env_admin',
            subjectType: 'user',
            subjectId: (string) $user->id,
            subjectLabel: "{$user->name} ({$user->email})",
            category: 'security',
            actorName: 'System',
        ));

        $this->info("Đã đồng bộ tài khoản Admin từ .env: {$user->name} <{$user->email}>");

        return self::SUCCESS;
    }
}
