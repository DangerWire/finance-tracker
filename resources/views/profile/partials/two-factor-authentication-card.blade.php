<section>
    <header class="flex items-start justify-between gap-4">
        <div>
            <h2 class="text-base font-bold tracking-tight text-white">
                {{ __('Two-Factor Authentication') }}
            </h2>
            <p class="mt-1 text-xs text-zinc-400">
                {{ __('Add an extra layer of security to your account using an authenticator app (TOTP).') }}
            </p>
        </div>

        @if ($user->hasTwoFactorEnabled())
            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-medium bg-emerald-500/10 text-emerald-400 border border-emerald-500/20 shrink-0">
                <span class="w-1.5 h-1.5 rounded-full bg-emerald-400"></span>
                {{ __('Enabled') }}
            </span>
        @elseif ($user->hasPendingTwoFactorSetup())
            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-medium bg-amber-500/10 text-amber-400 border border-amber-500/20 shrink-0">
                {{ __('Pending Setup') }}
            </span>
        @else
            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-medium bg-zinc-800 text-zinc-400 border border-white/[0.08] shrink-0">
                {{ __('Disabled') }}
            </span>
        @endif
    </header>

    @if (session('status') === 'two-factor-enabled')
        <div class="mt-4 p-3 rounded-xl bg-emerald-500/10 border border-emerald-500/20 text-xs text-emerald-400">
            {{ __('Two-factor authentication is now enabled. Save these recovery codes in a secure password manager.') }}
        </div>
    @elseif (session('status') === 'two-factor-recovery-codes-regenerated')
        <div class="mt-4 p-3 rounded-xl bg-emerald-500/10 border border-emerald-500/20 text-xs text-emerald-400">
            {{ __('Your recovery codes have been regenerated. Save these new codes immediately.') }}
        </div>
    @elseif (session('status') === 'two-factor-disabled')
        <div class="mt-4 p-3 rounded-xl bg-zinc-800/80 border border-white/[0.08] text-xs text-zinc-300">
            {{ __('Two-factor authentication has been disabled.') }}
        </div>
    @endif

    @if (session('two_factor_recovery_codes'))
        <div class="mt-5 p-4 rounded-xl bg-zinc-950/90 border border-amber-500/25 space-y-3">
            <div>
                <div class="text-xs font-semibold text-amber-300">{{ __('Recovery Codes') }}</div>
                <p class="text-[11px] text-zinc-400 mt-0.5">
                    {{ __('Each recovery code can only be used once if you lose access to your authenticator device.') }}
                </p>
            </div>
            <div class="grid grid-cols-2 gap-2 font-mono-num text-xs text-zinc-100">
                @foreach (session('two_factor_recovery_codes') as $recoveryCode)
                    <div class="px-3 py-1.5 rounded-lg bg-white/[0.04] border border-white/[0.06] text-center">
                        {{ $recoveryCode }}
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    <div class="mt-6">
        @if ($user->hasTwoFactorEnabled())
            <div class="space-y-4">
                <form method="POST" action="{{ route('profile.two-factor.recovery-codes') }}" class="p-4 rounded-xl bg-white/[0.03] border border-white/[0.06] space-y-3">
                    @csrf
                    <div class="text-xs font-medium text-zinc-200">{{ __('Recovery Codes') }}</div>
                    @if ($user->has_password)
                        <div>
                            <x-input-label for="recovery_current_password" :value="__('Current Password')" />
                            <x-text-input id="recovery_current_password" name="current_password" type="password" class="mt-1 block w-full" autocomplete="current-password" />
                            <x-input-error :messages="$errors->twoFactorRecovery->get('current_password')" class="mt-1.5" />
                        </div>
                    @else
                        <div>
                            <x-input-label for="recovery_totp_code" :value="__('Authenticator Code')" />
                            <x-text-input id="recovery_totp_code" name="code" type="text" inputmode="numeric" class="mt-1 block w-full font-mono-num" placeholder="123456" />
                            <x-input-error :messages="$errors->twoFactorRecovery->get('code')" class="mt-1.5" />
                        </div>
                    @endif
                    <button type="submit" class="inline-flex items-center px-3.5 py-2 text-xs font-semibold rounded-lg bg-white/[0.07] hover:bg-white/[0.12] text-white border border-white/[0.09] transition-colors">
                        {{ __('Regenerate Recovery Codes') }}
                    </button>
                </form>

                <form method="POST" action="{{ route('profile.two-factor.disable') }}" class="p-4 rounded-xl bg-rose-500/[0.04] border border-rose-500/20 space-y-3">
                    @csrf
                    @method('DELETE')
                    <div class="text-xs font-medium text-rose-300">{{ __('Disable 2FA') }}</div>
                    @if ($user->has_password)
                        <div>
                            <x-input-label for="disable_current_password" :value="__('Current Password')" />
                            <x-text-input id="disable_current_password" name="current_password" type="password" class="mt-1 block w-full" autocomplete="current-password" />
                            <x-input-error :messages="$errors->twoFactorDisable->get('current_password')" class="mt-1.5" />
                        </div>
                    @else
                        <div>
                            <x-input-label for="disable_totp_code" :value="__('Authenticator Code')" />
                            <x-text-input id="disable_totp_code" name="code" type="text" inputmode="numeric" class="mt-1 block w-full font-mono-num" placeholder="123456" />
                            <x-input-error :messages="$errors->twoFactorDisable->get('code')" class="mt-1.5" />
                        </div>
                    @endif
                    <x-danger-button>{{ __('Disable 2FA') }}</x-danger-button>
                </form>
            </div>
        @elseif ($user->hasPendingTwoFactorSetup() && $twoFactorQrCode)
            <div class="p-4 rounded-xl bg-white/[0.03] border border-amber-500/20 space-y-4">
                <p class="text-xs text-zinc-300">
                    {{ __('Scan this QR code with your authenticator app (Google Authenticator, 1Password, Authy), then enter the 6-digit code to activate.') }}
                </p>

                <div class="flex flex-col sm:flex-row sm:items-center gap-5">
                    <div class="p-2.5 rounded-xl bg-white w-fit shrink-0">
                        <img src="{{ $twoFactorQrCode }}" alt="{{ __('2FA QR Code') }}" class="w-40 h-40">
                    </div>

                    <div class="space-y-3 flex-1 min-w-0">
                        <div>
                            <div class="text-[11px] uppercase tracking-wider text-zinc-400">{{ __('Setup Key') }}</div>
                            <code class="mt-1 inline-block px-2.5 py-1.5 rounded-lg bg-zinc-950 border border-white/[0.08] font-mono-num text-xs text-emerald-400 break-all">
                                {{ $user->two_factor_secret }}
                            </code>
                        </div>

                        <form method="POST" action="{{ route('profile.two-factor.confirm') }}" class="space-y-3">
                            @csrf
                            <div>
                                <x-input-label for="confirm_totp_code" :value="__('Authenticator Code')" />
                                <x-text-input id="confirm_totp_code" name="code" type="text" inputmode="numeric" class="mt-1 block w-full font-mono-num" placeholder="123456" required />
                                <x-input-error :messages="$errors->twoFactorConfirmation->get('code')" class="mt-1.5" />
                            </div>

                            <div class="flex flex-wrap items-center gap-2.5">
                                <x-primary-button>{{ __('Confirm & Activate') }}</x-primary-button>
                            </div>
                        </form>

                        <form method="POST" action="{{ route('profile.two-factor.disable') }}">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="text-xs text-zinc-400 hover:text-zinc-200 underline">
                                {{ __('Cancel Setup') }}
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        @else
            <div class="p-4 rounded-xl bg-white/[0.02] border border-white/[0.06] flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <p class="text-xs text-zinc-400">
                    {{ __('You must confirm a 6-digit code before two-factor protection becomes active.') }}
                </p>

                <form method="POST" action="{{ route('profile.two-factor.enable') }}" class="shrink-0">
                    @csrf
                    <x-primary-button>{{ __('Enable 2FA') }}</x-primary-button>
                </form>
            </div>
        @endif
    </div>
</section>
