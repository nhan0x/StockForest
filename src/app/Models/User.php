<?php

namespace App\Models;

use App\Support\VaiTro;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'role', 'is_active', 'locked_at', 'last_login_at'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'locked_at' => 'datetime',
            'last_login_at' => 'datetime',
        ];
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->is_active
            && $this->locked_at === null
            && in_array($this->role, [VaiTro::ADMIN, VaiTro::NHAN_VIEN], true);
    }

    public function isAdmin(): bool
    {
        return $this->role === VaiTro::ADMIN && $this->is_active && $this->locked_at === null;
    }

    public function roleLabel(): string
    {
        return $this->role === VaiTro::ADMIN ? 'Admin' : 'Nhân viên kho';
    }
}
