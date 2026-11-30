<?php

namespace App\Modules\SharedKernel\Console;

use App\Models\User;
use App\Modules\SharedKernel\Application\Port\AuditRecord;
use App\Modules\SharedKernel\Application\Port\AuditRecorder;
use App\Support\VaiTro;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

final class CreateAdminCommand extends Command
{
    protected $signature = 'sf:admin:create
        {--name= : Tên hiển thị tài khoản Admin}
        {--email= : Email đăng nhập Admin}
        {--password= : Mật khẩu Admin (tối thiểu 8 ký tự)}';

    protected $description = 'Tạo hoặc cập nhật tài khoản Admin StockForest trên PostgreSQL';

    public function handle(AuditRecorder $audit): int
    {
        $name = (string) ($this->option('name') ?: $this->ask('Tên tài khoản Admin', 'Admin StockForest'));
        $email = strtolower(trim((string) ($this->option('email') ?: $this->ask('Email đăng nhập', 'admin@stockforest.local'))));
        $password = (string) ($this->option('password') ?: $this->secret('Mật khẩu (tối thiểu 8 ký tự)'));

        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('Email không hợp lệ.');

            return self::FAILURE;
        }

        if (strlen($password) < 8) {
            $this->error('Mật khẩu phải có ít nhất 8 ký tự.');

            return self::FAILURE;
        }

        $user = User::query()->updateOrCreate(
            ['email' => $email],
            [
                'name' => $name,
                'password' => Hash::make($password),
                'role' => VaiTro::ADMIN,
                'is_active' => true,
                'locked_at' => null,
            ]
        );

        $audit->record(new AuditRecord(
            module: 'identity',
            action: 'create_admin_cli',
            subjectType: 'user',
            subjectId: (string) $user->id,
            subjectLabel: "{$user->name} ({$user->email})",
            category: 'security',
            actorName: 'CLI',
        ));

        $this->info("Đã sẵn sàng tài khoản Admin: {$user->name} <{$user->email}> (ID: {$user->id})");

        return self::SUCCESS;
    }
}
