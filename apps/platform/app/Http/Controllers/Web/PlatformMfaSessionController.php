<?php

namespace App\Http\Controllers\Web;

use App\Domain\Authentication\Support\AuthenticationAudit;
use App\Domain\Authentication\Support\PlatformMfaAuthenticator;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class PlatformMfaSessionController extends Controller
{
    public function create(Request $request): View
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->isPlatformOperatorReady(), 403);

        return view('auth.platform-mfa');
    }

    public function store(
        Request $request,
        PlatformMfaAuthenticator $mfa,
        AuthenticationAudit $audit,
    ): RedirectResponse {
        $validated = $request->validate([
            'challenge' => ['required', 'string', 'min:6', 'max:32'],
        ]);
        $authenticatedUser = $request->user();
        abort_unless($authenticatedUser instanceof User, 401);

        $method = DB::transaction(function () use ($authenticatedUser, $validated, $mfa): ?string {
            $user = User::query()->whereKey($authenticatedUser->getKey())->lockForUpdate()->firstOrFail();
            if (! $user->isPlatformOperatorReady()) {
                return null;
            }

            return $mfa->verify($user, $validated['challenge']);
        }, attempts: 3);

        $audit->record(
            eventType: 'platform_session_mfa_verified',
            outcome: $method === null ? 'denied' : 'succeeded',
            email: $authenticatedUser->email,
            user: $authenticatedUser,
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
            metadata: ['mfa_method' => $method],
        );

        if ($method === null) {
            throw ValidationException::withMessages([
                'challenge' => 'The authenticator or recovery code is invalid.',
            ]);
        }

        $request->session()->put([
            'platform_mfa_user_id' => (string) $authenticatedUser->getKey(),
            'platform_mfa_verified_at' => now()->toIso8601String(),
        ]);

        return redirect()->intended('/platform');
    }
}
