<?php

namespace App\Http\Controllers;

use App\Services\TwoFactorAuthService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class TwoFactorAuthenticationController extends Controller
{
    /**
     * Begin TOTP setup by storing an unconfirmed secret on the user.
     */
    public function enable(Request $request, TwoFactorAuthService $twoFactor): RedirectResponse
    {
        $user = $request->user();

        if ($user->hasTwoFactorEnabled()) {
            return redirect()->route('profile.edit');
        }

        $user->forceFill([
            'two_factor_secret' => $twoFactor->generateSecret(),
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();

        return redirect()->route('profile.edit')->with('status', 'two-factor-setup-started');
    }

    /**
     * Confirm TOTP setup with a live code and issue one-time recovery codes.
     */
    public function confirm(Request $request, TwoFactorAuthService $twoFactor): RedirectResponse
    {
        $user = $request->user();

        if (! $user->hasPendingTwoFactorSetup()) {
            return redirect()->route('profile.edit');
        }

        $validated = $request->validateWithBag('twoFactorConfirmation', [
            'code' => ['required', 'string', 'max:20'],
        ]);

        if (! $twoFactor->verifyCode($user->id, (string) $user->two_factor_secret, (string) $validated['code'])) {
            return back()->withErrors([
                'code' => __('The provided two-factor authentication code is invalid.'),
            ], 'twoFactorConfirmation');
        }

        $recoveryCodes = $twoFactor->generateRecoveryCodes();

        $user->forceFill([
            'two_factor_recovery_codes' => $recoveryCodes,
            'two_factor_confirmed_at' => now(),
        ])->save();

        return redirect()->route('profile.edit')
            ->with('status', 'two-factor-enabled')
            ->with('two_factor_recovery_codes', $recoveryCodes);
    }

    /**
     * Generate a fresh set of single-use recovery codes.
     */
    public function regenerateRecoveryCodes(Request $request, TwoFactorAuthService $twoFactor): RedirectResponse
    {
        $user = $request->user();

        if (! $user->hasTwoFactorEnabled()) {
            return redirect()->route('profile.edit');
        }

        $this->validateOwnerConfirmation($request, $twoFactor, 'twoFactorRecovery');

        $recoveryCodes = $twoFactor->generateRecoveryCodes();

        $user->forceFill([
            'two_factor_recovery_codes' => $recoveryCodes,
        ])->save();

        return redirect()->route('profile.edit')
            ->with('status', 'two-factor-recovery-codes-regenerated')
            ->with('two_factor_recovery_codes', $recoveryCodes);
    }

    /**
     * Disable TOTP authentication or cancel a pending unconfirmed setup.
     */
    public function disable(Request $request, TwoFactorAuthService $twoFactor): RedirectResponse
    {
        $user = $request->user();

        if ($user->hasTwoFactorEnabled()) {
            $this->validateOwnerConfirmation($request, $twoFactor, 'twoFactorDisable');
        }

        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();

        return redirect()->route('profile.edit')->with('status', 'two-factor-disabled');
    }

    /**
     * Require either current password or an active TOTP code for OAuth-only users.
     */
    private function validateOwnerConfirmation(Request $request, TwoFactorAuthService $twoFactor, string $errorBag): void
    {
        $user = $request->user();

        if ($user->has_password) {
            $request->validateWithBag($errorBag, [
                'current_password' => ['required', 'current_password'],
            ]);

            return;
        }

        $validated = $request->validateWithBag($errorBag, [
            'code' => ['required', 'string', 'max:20'],
        ]);

        if (! $twoFactor->verifyCode($user->id, (string) $user->two_factor_secret, (string) $validated['code'])) {
            abort(redirect()->route('profile.edit')->withErrors([
                'code' => __('The provided two-factor authentication code is invalid.'),
            ], $errorBag));
        }
    }
}
