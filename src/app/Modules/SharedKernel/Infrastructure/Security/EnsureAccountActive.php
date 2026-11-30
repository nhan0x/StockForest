<?php

namespace App\Modules\SharedKernel\Infrastructure\Security;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Nếu tài khoản bị khoá hoặc vô hiệu hoá trong khi đang có phiên đăng nhập,
 * lập tức thu hồi phiên và chuyển về trang đăng nhập.
 */
final class EnsureAccountActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();

        if ($user instanceof User && (! $user->is_active || $user->locked_at !== null)) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('filament.admin.auth.login');
        }

        return $next($request);
    }
}
