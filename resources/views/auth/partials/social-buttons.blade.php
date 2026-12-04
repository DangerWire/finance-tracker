@inject('socialAuth', 'App\Services\SocialAuthService')
@php
    $configuredProviders = $socialAuth->configuredProviders();
@endphp

@if ($errors->has('oauth'))
    <div class="mt-4 p-3 rounded-xl bg-rose-500/10 border border-rose-500/20 text-xs text-rose-400">
        {{ $errors->first('oauth') }}
    </div>
@endif

@if ($configuredProviders !== [])
    <div class="mt-6">
        <div class="relative flex items-center justify-center mb-4">
            <span class="w-full border-t border-white/[0.06]"></span>
            <span class="px-3 text-[11px] uppercase tracking-wider text-zinc-500 bg-[#0c0d12] whitespace-nowrap">
                {{ __('Or continue with') }}
            </span>
            <span class="w-full border-t border-white/[0.06]"></span>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
            @foreach ($configuredProviders as $provider)
                <a
                    href="{{ route('auth.social.redirect', $provider['key']) }}"
                    class="w-full inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-lg border border-white/[0.08] bg-zinc-900/80 hover:bg-zinc-800/90 text-xs font-medium text-zinc-200 hover:text-white transition duration-150 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-400/70"
                >
                    @if ($provider['key'] === 'google')
                        <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" aria-hidden="true">
                            <path fill="#EA4335" d="M12 10.2v3.9h5.5c-.24 1.25-.95 2.31-2.02 3.02l3.27 2.54c1.91-1.76 3.01-4.35 3.01-7.44 0-.71-.06-1.39-.18-2.02H12z"/>
                            <path fill="#34A853" d="M12 22c2.7 0 4.97-.89 6.63-2.42l-3.27-2.54c-.9.61-2.05.97-3.36.97-2.59 0-4.78-1.75-5.57-4.1H3.06v2.62C4.71 19.8 8.1 22 12 22z"/>
                            <path fill="#FBBC05" d="M6.43 13.91a5.9 5.9 0 010-3.82V7.47H3.06a9.99 9.99 0 000 9.06l3.37-2.62z"/>
                            <path fill="#4285F4" d="M12 5.99c1.47 0 2.79.51 3.83 1.5l2.87-2.87C16.96 2.99 14.7 2 12 2 8.1 2 4.71 4.2 3.06 7.47l3.37 2.62c.79-2.35 2.98-4.1 5.57-4.1z"/>
                        </svg>
                        <span>{{ __('Continue with Google') }}</span>
                    @elseif ($provider['key'] === 'github')
                        <svg class="w-4 h-4 shrink-0 text-white" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                            <path fill-rule="evenodd" clip-rule="evenodd" d="M12 2C6.477 2 2 6.484 2 12.017c0 4.425 2.865 8.18 6.839 9.504.5.092.682-.217.682-.483 0-.237-.008-.868-.013-1.703-2.782.605-3.369-1.343-3.369-1.343-.454-1.158-1.11-1.466-1.11-1.466-.908-.62.069-.608.069-.608 1.003.07 1.53 1.032 1.53 1.032.892 1.53 2.341 1.088 2.91.832.092-.647.35-1.088.636-1.338-2.22-.253-4.555-1.113-4.555-4.951 0-1.093.39-1.988 1.029-2.688-.103-.253-.446-1.272.098-2.65 0 0 .84-.27 2.75 1.026A9.564 9.564 0 0112 6.844c.85.004 1.705.115 2.504.337 1.909-1.296 2.747-1.027 2.747-1.027.546 1.379.202 2.398.1 2.651.64.7 1.028 1.595 1.028 2.688 0 3.848-2.339 4.695-4.566 4.943.359.309.678.92.678 1.855 0 1.338-.012 2.419-.012 2.747 0 .268.18.58.688.482A10.019 10.019 0 0022 12.017C22 6.484 17.522 2 12 2z"/>
                        </svg>
                        <span>{{ __('Continue with GitHub') }}</span>
                    @endif
                </a>
            @endforeach
        </div>
    </div>
@endif
