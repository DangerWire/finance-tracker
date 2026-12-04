<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\SocialAccount;
use App\Models\User;
use App\Services\SocialAuthService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Socialite\Contracts\User as SocialiteUser;
use Laravel\Socialite\Facades\Socialite;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirectResponse;
use Throwable;

class SocialAuthController extends Controller
{
    /**
     * Redirect the visitor or authenticated user to the OAuth provider.
     */
    public function redirect(string $provider, SocialAuthService $social): SymfonyRedirectResponse
    {
        abort_unless($social->isSupported($provider), 404);

        if (! $social->isConfigured($provider)) {
            $target = Auth::check() ? route('profile.edit') : route('login');

            return redirect($target)->withErrors([
                'oauth' => __(':provider login is not configured yet.', ['provider' => $social->providerLabel($provider)]),
            ]);
        }

        return Socialite::driver($provider)->redirect();
    }

    /**
     * Handle the OAuth callback for sign-in, auto-linking, or profile linking.
     */
    public function callback(Request $request, string $provider, SocialAuthService $social): RedirectResponse
    {
        abort_unless($social->isSupported($provider), 404);

        if (! $social->isConfigured($provider)) {
            return redirect(Auth::check() ? route('profile.edit') : route('login'))->withErrors([
                'oauth' => __(':provider login is not configured yet.', ['provider' => $social->providerLabel($provider)]),
            ]);
        }

        try {
            $socialUser = Socialite::driver($provider)->user();
        } catch (Throwable $exception) {
            Log::warning('OAuth callback failed', [
                'provider' => $provider,
                'message' => $exception->getMessage(),
            ]);

            return redirect(Auth::check() ? route('profile.edit') : route('login'))->withErrors([
                'oauth' => __('Could not authenticate with :provider. Please try again.', ['provider' => $social->providerLabel($provider)]),
            ]);
        }

        $providerId = (string) $socialUser->getId();
        $email = $this->normalizedEmail($socialUser->getEmail());

        if ($providerId === '') {
            return redirect(Auth::check() ? route('profile.edit') : route('login'))->withErrors([
                'oauth' => __(':provider did not return a valid account identifier.', ['provider' => $social->providerLabel($provider)]),
            ]);
        }

        if ($request->user()) {
            return $this->linkAuthenticatedUser($request->user(), $provider, $providerId, $email, $socialUser->getAvatar(), $social);
        }

        $existingAccount = SocialAccount::query()
            ->where('provider', $provider)
            ->where('provider_id', $providerId)
            ->with('user')
            ->first();

        if ($existingAccount?->user) {
            $existingAccount->forceFill([
                'provider_email' => $email,
                'avatar' => $socialUser->getAvatar(),
            ])->save();

            return $this->completeLogin($request, $existingAccount->user);
        }

        if ($email === null || ! $this->hasVerifiedEmail($provider, $socialUser)) {
            return redirect()->route('login')->withErrors([
                'oauth' => __(':provider must provide a verified email address to sign in.', ['provider' => $social->providerLabel($provider)]),
            ]);
        }

        $user = DB::transaction(function () use ($provider, $providerId, $email, $socialUser): User {
            $matchedUser = User::whereRaw('LOWER(email) = ?', [$email])->first();

            if (! $matchedUser) {
                $displayName = trim((string) ($socialUser->getName() ?: $socialUser->getNickname() ?: Str::before($email, '@')));

                $matchedUser = new User([
                    'name' => $displayName !== '' ? Str::limit($displayName, 255, '') : 'Finance User',
                    'email' => $email,
                    'currency' => config('finance.base_currency', 'CNY'),
                ]);
                $matchedUser->forceFill([
                    'password' => Hash::make(Str::random(64)),
                    'email_verified_at' => now(),
                    'has_password' => false,
                ])->save();
            } elseif ($matchedUser->email_verified_at === null) {
                $matchedUser->forceFill(['email_verified_at' => now()])->save();
            }

            SocialAccount::updateOrCreate(
                [
                    'user_id' => $matchedUser->id,
                    'provider' => $provider,
                ],
                [
                    'provider_id' => $providerId,
                    'provider_email' => $email,
                    'avatar' => $socialUser->getAvatar(),
                ],
            );

            return $matchedUser;
        });

        return $this->completeLogin($request, $user);
    }

    /**
     * Disconnect an OAuth provider from the authenticated user's profile.
     */
    public function unlink(Request $request, string $provider, SocialAuthService $social): RedirectResponse
    {
        abort_unless($social->isSupported($provider), 404);

        $user = $request->user();
        $account = $user->socialAccounts()->where('provider', $provider)->first();

        if (! $account) {
            return redirect()->route('profile.edit');
        }

        if (! $user->has_password && $user->socialAccounts()->count() <= 1) {
            return redirect()->route('profile.edit')->withErrors([
                'oauth' => __('Set a password or link another sign-in provider before disconnecting :provider.', ['provider' => $social->providerLabel($provider)]),
            ], 'socialAccounts');
        }

        $account->delete();

        return redirect()->route('profile.edit')->with('status', 'social-account-unlinked');
    }

    private function linkAuthenticatedUser(
        User $user,
        string $provider,
        string $providerId,
        ?string $email,
        ?string $avatar,
        SocialAuthService $social,
    ): RedirectResponse {
        $claimedElsewhere = SocialAccount::query()
            ->where('provider', $provider)
            ->where('provider_id', $providerId)
            ->where('user_id', '!=', $user->id)
            ->exists();

        if ($claimedElsewhere) {
            return redirect()->route('profile.edit')->withErrors([
                'oauth' => __('This :provider account is already linked to another user.', ['provider' => $social->providerLabel($provider)]),
            ], 'socialAccounts');
        }

        SocialAccount::updateOrCreate(
            [
                'user_id' => $user->id,
                'provider' => $provider,
            ],
            [
                'provider_id' => $providerId,
                'provider_email' => $email,
                'avatar' => $avatar,
            ],
        );

        return redirect()->route('profile.edit')->with('status', 'social-account-linked');
    }

    private function completeLogin(Request $request, User $user): RedirectResponse
    {
        if ($user->hasTwoFactorEnabled()) {
            $request->session()->regenerate();
            $request->session()->put([
                'two_factor.login.id' => $user->getKey(),
                'two_factor.login.remember' => true,
                'two_factor.login.expires_at' => now()->addMinutes(5)->timestamp,
            ]);

            return redirect()->route('two-factor.challenge');
        }

        Auth::login($user, true);
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard', absolute: false));
    }

    private function normalizedEmail(?string $email): ?string
    {
        if (! is_string($email)) {
            return null;
        }

        $normalized = strtolower(trim($email));

        return filter_var($normalized, FILTER_VALIDATE_EMAIL) ? $normalized : null;
    }

    private function hasVerifiedEmail(string $provider, SocialiteUser $socialUser): bool
    {
        $raw = isset($socialUser->user) && is_array($socialUser->user) ? $socialUser->user : [];

        if (($raw['email_verified'] ?? null) === false || ($raw['verified_email'] ?? null) === false || ($raw['verified'] ?? null) === false) {
            return false;
        }

        if ($provider === 'google' && array_key_exists('email_verified', $raw)) {
            return $raw['email_verified'] === true;
        }

        return true;
    }
}
