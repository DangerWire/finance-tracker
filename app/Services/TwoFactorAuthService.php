<?php

namespace App\Services;

use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\Cache;
use PragmaRX\Google2FA\Google2FA;

class TwoFactorAuthService
{
    public function __construct(
        private readonly Google2FA $google2fa,
    ) {}

    /**
     * Generate a new 32-character Base32 TOTP secret.
     */
    public function generateSecret(): string
    {
        return $this->google2fa->generateSecretKey(32);
    }

    /**
     * Render the provisioning QR code as a base64 SVG data URI so templates
     * never need raw HTML output.
     */
    public function qrCodeDataUri(User $user, string $secret): string
    {
        $issuer = (string) config('app.name', 'Finance Tracker');
        $otpAuthUrl = $this->google2fa->getQRCodeUrl($issuer, $user->email, $secret);

        $writer = new Writer(
            new ImageRenderer(
                new RendererStyle(200, 1),
                new SvgImageBackEnd,
            )
        );

        return 'data:image/svg+xml;base64,'.base64_encode($writer->writeString($otpAuthUrl));
    }

    /**
     * Verify a 6-digit TOTP code and block immediate replay within 90 seconds.
     */
    public function verifyCode(int $userId, string $secret, string $code): bool
    {
        $cleanCode = preg_replace('/[\s-]+/', '', $code) ?? '';

        if (! preg_match('/^\d{6}$/', $cleanCode)) {
            return false;
        }

        if (! $this->google2fa->verifyKey($secret, $cleanCode, 1)) {
            return false;
        }

        $replayKey = "2fa_used:{$userId}:".hash('sha256', $cleanCode);

        return Cache::add($replayKey, true, 90);
    }

    /**
     * Generate cryptographically random single-use recovery codes.
     *
     * @return array<int, string>
     */
    public function generateRecoveryCodes(int $count = 8): array
    {
        $codes = [];

        for ($i = 0; $i < $count; $i++) {
            $hex = strtoupper(bin2hex(random_bytes(5)));
            $codes[] = substr($hex, 0, 5).'-'.substr($hex, 5, 5);
        }

        return $codes;
    }

    /**
     * Verify and burn a single-use recovery code for the user.
     */
    public function consumeRecoveryCode(User $user, string $input): bool
    {
        $normalizedInput = strtoupper(preg_replace('/\s+/', '', trim($input)) ?? '');
        if ($normalizedInput === '') {
            return false;
        }

        $codes = $user->two_factor_recovery_codes;
        if (! is_array($codes) || $codes === []) {
            return false;
        }

        $matchedIndex = null;

        foreach ($codes as $index => $storedCode) {
            if (! is_string($storedCode)) {
                continue;
            }

            if (hash_equals(strtoupper(trim($storedCode)), $normalizedInput)) {
                $matchedIndex = $index;
                break;
            }
        }

        if ($matchedIndex === null) {
            return false;
        }

        unset($codes[$matchedIndex]);

        $user->forceFill([
            'two_factor_recovery_codes' => array_values($codes),
        ])->save();

        return true;
    }
}
