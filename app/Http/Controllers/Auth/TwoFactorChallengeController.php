<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\TwoFactorAuthService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class TwoFactorChallengeController extends Controller
{
    /**
     * Show the two-factor authentication challenge screen.
     */
    public function create(Request $request): View|RedirectResponse
    {
        if (! $this->pendingUser($request)) {
            $this->clearPendingSession($request);

            return redirect()->route('login');
        }

        return view('auth.two-factor-challenge');
    }

    /**
     * Verify the TOTP or recovery code and complete login.
     */
    public function store(Request $request, TwoFactorAuthService $twoFactor): RedirectResponse
    {
        $user = $this->pendingUser($request);
        if (! $user) {
            $this->clearPendingSession($request);

            return redirect()->route('login')->withErrors([
                'email' => __('Your two-factor login session expired. Please sign in again.'),
            ]);
        }

        $validated = $request->validate([
            'code' => ['nullable', 'string', 'max:20'],
            'recovery_code' => ['nullable', 'string', 'max:32'],
        ]);

        $code = trim((string) ($validated['code'] ?? ''));
        $recoveryCode = trim((string) ($validated['recovery_code'] ?? ''));

        if ($recoveryCode !== '') {
            if (! $twoFactor->consumeRecoveryCode($user, $recoveryCode)) {
                return back()->withErrors([
                    'recovery_code' => __('The provided recovery code is invalid.'),
                ]);
            }
        } elseif ($code !== '') {
            if (! $twoFactor->verifyCode($user->id, (string) $user->two_factor_secret, $code)) {
                return back()->withErrors([
                    'code' => __('The provided authentication code is invalid.'),
                ]);
            }
        } else {
            return back()->withErrors([
                'code' => __('Enter your 6-digit authenticator code or a recovery code.'),
            ]);
        }

        $remember = (bool) $request->session()->get('two_factor.login.remember', false);
        $this->clearPendingSession($request);

        Auth::login($user, $remember);
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard', absolute: false));
    }

    private function pendingUser(Request $request): ?User
    {
        $userId = $request->session()->get('two_factor.login.id');
        $expiresAt = (int) $request->session()->get('two_factor.login.expires_at', 0);

        if (! $userId || $expiresAt < now()->timestamp) {
            return null;
        }

        $user = User::find($userId);

        return ($user && $user->hasTwoFactorEnabled()) ? $user : null;
    }

    private function clearPendingSession(Request $request): void
    {
        $request->session()->forget([
            'two_factor.login.id',
            'two_factor.login.remember',
            'two_factor.login.expires_at',
        ]);
    }
}
