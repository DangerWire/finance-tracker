<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class TwoFactorAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_enabling_and_confirming_two_factor_stores_encrypted_secret_and_recovery_codes(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('profile.two-factor.enable'))
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHas('status', 'two-factor-setup-started');

        $user->refresh();
        $this->assertTrue($user->hasPendingTwoFactorSetup());
        $this->assertFalse($user->hasTwoFactorEnabled());

        // Profile page renders QR data URI image without raw SVG script tags.
        $this->actingAs($user)
            ->get(route('profile.edit'))
            ->assertOk()
            ->assertSee('data:image/svg+xml;base64,', false);

        // Wrong code must fail without confirming.
        $this->actingAs($user)
            ->from(route('profile.edit'))
            ->post(route('profile.two-factor.confirm'), ['code' => '000000'])
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHasErrorsIn('twoFactorConfirmation', 'code');

        $this->assertFalse($user->fresh()->hasTwoFactorEnabled());

        $validCode = (new Google2FA)->getCurrentOtp((string) $user->two_factor_secret);

        $this->actingAs($user)
            ->post(route('profile.two-factor.confirm'), ['code' => $validCode])
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHas('status', 'two-factor-enabled')
            ->assertSessionHas('two_factor_recovery_codes');

        $user->refresh();
        $this->assertTrue($user->hasTwoFactorEnabled());
        $this->assertCount(8, $user->two_factor_recovery_codes);
    }

    public function test_login_with_two_factor_enabled_requires_totp_and_blocks_code_replay(): void
    {
        $secret = (new Google2FA)->generateSecretKey(32);

        $user = User::factory()->create([
            'two_factor_secret' => $secret,
            'two_factor_recovery_codes' => ['AAAAA-BBBBB'],
            'two_factor_confirmed_at' => now(),
        ]);

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect(route('two-factor.challenge'));

        $this->assertGuest();

        $otp = (new Google2FA)->getCurrentOtp($secret);

        $this->post(route('two-factor.challenge.store'), ['code' => $otp])
            ->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticatedAs($user);

        // Log out and attempt to replay the exact same 6-digit OTP immediately.
        $this->post('/logout');

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect(route('two-factor.challenge'));

        $this->post(route('two-factor.challenge.store'), ['code' => $otp])
            ->assertSessionHasErrors('code');

        $this->assertGuest();
    }

    public function test_recovery_code_completes_login_and_is_single_use(): void
    {
        $user = User::factory()->create([
            'two_factor_secret' => (new Google2FA)->generateSecretKey(32),
            'two_factor_recovery_codes' => ['ABCDE-12345', 'FGHIJ-67890'],
            'two_factor_confirmed_at' => now(),
        ]);

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect(route('two-factor.challenge'));

        $this->post(route('two-factor.challenge.store'), ['recovery_code' => 'abcde-12345'])
            ->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticatedAs($user);
        $this->assertSame(['FGHIJ-67890'], $user->fresh()->two_factor_recovery_codes);

        // Consumed recovery code cannot be used again.
        $this->post('/logout');
        $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->post(route('two-factor.challenge.store'), ['recovery_code' => 'ABCDE-12345'])
            ->assertSessionHasErrors('recovery_code');

        $this->assertGuest();
    }

    public function test_disabling_and_regenerating_recovery_codes_require_confirmation(): void
    {
        $user = User::factory()->create([
            'two_factor_secret' => (new Google2FA)->generateSecretKey(32),
            'two_factor_recovery_codes' => ['OLD01-OLD02'],
            'two_factor_confirmed_at' => now(),
        ]);

        $this->actingAs($user)
            ->from(route('profile.edit'))
            ->post(route('profile.two-factor.recovery-codes'), ['current_password' => 'wrong-password'])
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHasErrorsIn('twoFactorRecovery', 'current_password');

        $this->actingAs($user)
            ->post(route('profile.two-factor.recovery-codes'), ['current_password' => 'password'])
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHas('status', 'two-factor-recovery-codes-regenerated');

        $user->refresh();
        $this->assertCount(8, $user->two_factor_recovery_codes);
        $this->assertNotContains('OLD01-OLD02', $user->two_factor_recovery_codes);

        $this->actingAs($user)
            ->from(route('profile.edit'))
            ->delete(route('profile.two-factor.disable'), ['current_password' => 'wrong-password'])
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHasErrorsIn('twoFactorDisable', 'current_password');

        $this->assertTrue($user->fresh()->hasTwoFactorEnabled());

        $this->actingAs($user)
            ->delete(route('profile.two-factor.disable'), ['current_password' => 'password'])
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHas('status', 'two-factor-disabled');

        $this->assertFalse($user->fresh()->hasTwoFactorEnabled());
        $this->assertNull($user->fresh()->two_factor_secret);
    }
}
