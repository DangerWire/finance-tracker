<?php

namespace App\Services;

class SocialAuthService
{
    /**
     * Supported OAuth providers exposed by Socialite.
     *
     * @var array<int, string>
     */
    public const PROVIDERS = ['google', 'github'];

    /**
     * Determine whether the provider slug is supported by this application.
     */
    public function isSupported(string $provider): bool
    {
        return in_array($provider, self::PROVIDERS, true);
    }

    /**
     * Determine whether client credentials are configured for the provider.
     */
    public function isConfigured(string $provider): bool
    {
        if (! $this->isSupported($provider)) {
            return false;
        }

        return filled(config("services.{$provider}.client_id"))
            && filled(config("services.{$provider}.client_secret"));
    }

    /**
     * Return every supported provider along with its label and availability.
     *
     * @return array<int, array{key: string, label: string, configured: bool}>
     */
    public function configuredProviders(): array
    {
        return array_values(array_filter(
            $this->allProviders(),
            fn (array $item): bool => $item['configured']
        ));
    }

    /**
     * Return all supported providers and their configuration status.
     *
     * @return array<int, array{key: string, label: string, configured: bool}>
     */
    public function allProviders(): array
    {
        return array_map(fn (string $provider): array => [
            'key' => $provider,
            'label' => $this->providerLabel($provider),
            'configured' => $this->isConfigured($provider),
        ], self::PROVIDERS);
    }

    /**
     * Human-readable provider display name.
     */
    public function providerLabel(string $provider): string
    {
        return match ($provider) {
            'google' => 'Google',
            'github' => 'GitHub',
            default => ucfirst($provider),
        };
    }
}
