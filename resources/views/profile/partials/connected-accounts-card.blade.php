<section>
    <header class="flex items-start justify-between gap-4">
        <div>
            <h2 class="text-base font-bold tracking-tight text-white">
                {{ __('Connected Accounts') }}
            </h2>
            <p class="mt-1 text-xs text-zinc-400">
                {{ __('Link Google or GitHub for one-click sign-in to Finance Tracker.') }}
            </p>
        </div>
    </header>

    @if (session('status') === 'social-account-linked')
        <div class="mt-4 p-3 rounded-xl bg-emerald-500/10 border border-emerald-500/20 text-xs text-emerald-400">
            {{ __('Social account connected successfully.') }}
        </div>
    @elseif (session('status') === 'social-account-unlinked')
        <div class="mt-4 p-3 rounded-xl bg-zinc-800/80 border border-white/[0.08] text-xs text-zinc-300">
            {{ __('Social account disconnected.') }}
        </div>
    @endif

    @if ($errors->socialAccounts->has('oauth'))
        <div class="mt-4 p-3 rounded-xl bg-rose-500/10 border border-rose-500/20 text-xs text-rose-400">
            {{ $errors->socialAccounts->first('oauth') }}
        </div>
    @endif

    <div class="mt-6 space-y-3">
        @foreach ($socialProviders as $provider)
            @php
                $linked = $socialAccounts->get($provider['key']);
            @endphp
            <div class="p-4 rounded-xl bg-white/[0.03] border border-white/[0.06] flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div class="flex items-center gap-3 min-w-0">
                    <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-white/[0.08] bg-zinc-900">
                        @if ($provider['key'] === 'google')
                            <svg class="w-4 h-4" viewBox="0 0 24 24" aria-hidden="true">
                                <path fill="#EA4335" d="M12 10.2v3.9h5.5c-.24 1.25-.95 2.31-2.02 3.02l3.27 2.54c1.91-1.76 3.01-4.35 3.01-7.44 0-.71-.06-1.39-.18-2.02H12z"/>
                                <path fill="#34A853" d="M12 22c2.7 0 4.97-.89 6.63-2.42l-3.27-2.54c-.9.61-2.05.97-3.36.97-2.59 0-4.78-1.75-5.57-4.1H3.06v2.62C4.71 19.8 8.1 22 12 22z"/>
                                <path fill="#FBBC05" d="M6.43 13.91a5.9 5.9 0 010-3.82V7.47H3.06a9.99 9.99 0 000 9.06l3.37-2.62z"/>
                                <path fill="#4285F4" d="M12 5.99c1.47 0 2.79.51 3.83 1.5l2.87-2.87C16.96 2.99 14.7 2 12 2 8.1 2 4.71 4.2 3.06 7.47l3.37 2.62c.79-2.35 2.98-4.1 5.57-4.1z"/>
                            </svg>
                        @else
                            <svg class="w-4 h-4 text-white" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                <path fill-rule="evenodd" clip-rule="evenodd" d="M12 2C6.477 2 2 6.484 2 12.017c0 4.425 2.865 8.18 6.839 9.504.5.092.682-.217.682-.483 0-.237-.008-.868-.013-1.703-2.782.605-3.369-1.343-3.369-1.343-.454-1.158-1.11-1.466-1.11-1.466-.908-.62.069-.608.069-.608 1.003.07 1.53 1.032 1.53 1.032.892 1.53 2.341 1.088 2.91.832.092-.647.35-1.088.636-1.338-2.22-.253-4.555-1.113-4.555-4.951 0-1.093.39-1.988 1.029-2.688-.103-.253-.446-1.272.098-2.65 0 0 .84-.27 2.75 1.026A9.564 9.564 0 0112 6.844c.85.004 1.705.115 2.504.337 1.909-1.296 2.747-1.027 2.747-1.027.546 1.379.202 2.398.1 2.651.64.7 1.028 1.595 1.028 2.688 0 3.848-2.339 4.695-4.566 4.943.359.309.678.92.678 1.855 0 1.338-.012 2.419-.012 2.747 0 .268.18.58.688.482A10.019 10.019 0 0022 12.017C22 6.484 17.522 2 12 2z"/>
                            </svg>
                        @endif
                    </div>

                    <div class="min-w-0">
                        <div class="text-sm font-semibold text-white">{{ $provider['label'] }}</div>
                        @if ($linked)
                            <div class="text-xs text-emerald-400 truncate">
                                {{ $linked->provider_email ?: __('Connected') }}
                            </div>
                        @elseif (! $provider['configured'])
                            <div class="text-xs text-zinc-500">
                                {{ __('Not configured in .env') }}
                            </div>
                        @else
                            <div class="text-xs text-zinc-400">
                                {{ __('Not Connected') }}
                            </div>
                        @endif
                    </div>
                </div>

                <div class="shrink-0">
                    @if ($linked)
                        <form method="POST" action="{{ route('profile.social.unlink', $provider['key']) }}">
                            @csrf
                            @method('DELETE')
                            <button
                                type="submit"
                                class="inline-flex items-center px-3 py-1.5 text-xs font-medium rounded-lg bg-rose-500/10 text-rose-400 hover:bg-rose-500/20 border border-rose-500/20 transition-colors"
                            >
                                {{ __('Disconnect') }}
                            </button>
                        </form>
                    @elseif ($provider['configured'])
                        <a
                            href="{{ route('auth.social.redirect', $provider['key']) }}"
                            class="inline-flex items-center px-3.5 py-1.5 text-xs font-semibold rounded-lg bg-white/[0.07] hover:bg-white/[0.12] text-white border border-white/[0.09] transition-colors"
                        >
                            {{ __('Connect') }}
                        </a>
                    @endif
                </div>
            </div>
        @endforeach
    </div>
</section>
