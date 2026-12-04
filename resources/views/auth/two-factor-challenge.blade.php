<x-guest-layout>
    <div x-data="{ recovery: {{ $errors->has('recovery_code') ? 'true' : 'false' }} }">
        <div class="mb-6">
            <h1 class="text-xl font-bold tracking-tight text-white">{{ __('Two-Factor Authentication') }}</h1>
            <p class="text-xs text-zinc-400 mt-1" x-show="! recovery">
                {{ __('Confirm access to your account by entering the authentication code provided by your authenticator application.') }}
            </p>
            <p class="text-xs text-zinc-400 mt-1" x-show="recovery" style="display: none;">
                {{ __('Confirm access to your account by entering one of your emergency recovery codes.') }}
            </p>
        </div>

        <form method="POST" action="{{ route('two-factor.challenge.store') }}" class="space-y-4">
            @csrf

            <div x-show="! recovery">
                <x-input-label for="code" :value="__('Authentication Code')" />
                <x-text-input
                    id="code"
                    class="block w-full font-mono-num tracking-[0.25em] text-center"
                    type="text"
                    inputmode="numeric"
                    name="code"
                    autofocus
                    autocomplete="one-time-code"
                    placeholder="123456"
                    x-ref="code"
                    ::disabled="recovery"
                />
                <x-input-error :messages="$errors->get('code')" class="mt-1.5" />
            </div>

            <div x-show="recovery" style="display: none;">
                <x-input-label for="recovery_code" :value="__('Recovery Code')" />
                <x-text-input
                    id="recovery_code"
                    class="block w-full font-mono-num uppercase tracking-widest text-center"
                    type="text"
                    name="recovery_code"
                    autocomplete="off"
                    placeholder="XXXXX-XXXXX"
                    x-ref="recovery_code"
                    ::disabled="! recovery"
                />
                <x-input-error :messages="$errors->get('recovery_code')" class="mt-1.5" />
            </div>

            <div class="flex items-center justify-between pt-1">
                <button
                    type="button"
                    class="text-xs text-zinc-400 hover:text-zinc-200 underline transition-colors"
                    x-show="! recovery"
                    @click="
                        recovery = true;
                        $nextTick(() => $refs.recovery_code.focus());
                    "
                >
                    {{ __('Use a recovery code') }}
                </button>

                <button
                    type="button"
                    class="text-xs text-zinc-400 hover:text-zinc-200 underline transition-colors"
                    x-show="recovery"
                    style="display: none;"
                    @click="
                        recovery = false;
                        $nextTick(() => $refs.code.focus());
                    "
                >
                    {{ __('Use an authentication code') }}
                </button>

                <a href="{{ route('login') }}" class="text-xs text-zinc-400 hover:text-zinc-200 transition-colors">
                    {{ __('Back to login') }}
                </a>
            </div>

            <div class="pt-2">
                <x-primary-button class="w-full justify-center py-2.5 text-xs">
                    {{ __('Verify and Sign In') }}
                </x-primary-button>
            </div>
        </form>
    </div>
</x-guest-layout>
