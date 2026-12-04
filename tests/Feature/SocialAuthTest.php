<?php

namespace Tests\Feature;

use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Hash;
use Laravel\Socialite\Contracts\User as SocialiteUserContract;
use Laravel\Socialite\Facades\Socialite;
use Mockery;
use Tests\TestCase;

class SocialAuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('services.google', [
            'client_id' => 'google-client-id',
            'client_secret' => 'google-client-secret',
            'redirect' => '/auth/google/callback',
        ]);

        Config::set('services.github', [
            'client_id' => 'github-client-id',
            'client_secret' => 'github-client-secret',
            'redirect' => '/auth/github/callback',
        ]);
    }

    public function test_unconfigured_provider_redirects_back_to_login_with_error(): void
    {
        Config::set('services.google.client_id', null);

        $this->get(route('auth.social.redirect', 'google'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('oauth');
    }

    public function test_new_user_signup_via_google_creates_user_and_social_account(): void
    {
        $this->mockSocialiteUser('google', 'google-123', 'alex@example.com', 'Alex Chen', ['email_verified' => true]);

        $response = $this->get(route('auth.social.callback', 'google'));

        $response->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticated();

        $user = User::where('email', 'alex@example.com')->firstOrFail();
        $this->assertFalse($user->has_password);
        $this->assertNotNull($user->email_verified_at);

        $this->assertDatabaseHas('social_accounts', [
            'user_id' => $user->id,
            'provider' => 'google',
            'provider_id' => 'google-123',
            'provider_email' => 'alex@example.com',
        ]);
    }

    public function test_existing_user_with_verified_email_is_auto_linked_on_oauth_login(): void
    {
        $user = User::factory()->create(['email' => 'verified@example.com']);

        $this->mockSocialiteUser('github', 'gh-777', 'verified@example.com', 'Verified User');

        $this->get(route('auth.social.callback', 'github'))
            ->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticatedAs($user);

        $this->assertDatabaseHas('social_accounts', [
            'user_id' => $user->id,
            'provider' => 'github',
            'provider_id' => 'gh-777',
        ]);
    }

    public function test_unverified_oauth_email_refuses_auto_linking(): void
    {
        $user = User::factory()->create(['email' => 'victim@example.com']);

        $this->mockSocialiteUser('google', 'google-evil', 'victim@example.com', 'Attacker', ['email_verified' => false]);

        $this->get(route('auth.social.callback', 'google'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('oauth');

        $this->assertGuest();
        $this->assertDatabaseCount('social_accounts', 0);
        $this->assertSame('victim@example.com', $user->fresh()->email);
    }

    public function test_oauth_login_with_two_factor_enabled_requires_challenge_before_authentication(): void
    {
        $user = User::factory()->create([
            'email' => '2fa-user@example.com',
            'two_factor_secret' => 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP',
            'two_factor_recovery_codes' => ['AAAAA-BBBBB'],
            'two_factor_confirmed_at' => now(),
        ]);

        SocialAccount::create([
            'user_id' => $user->id,
            'provider' => 'google',
            'provider_id' => 'google-2fa',
            'provider_email' => $user->email,
        ]);

        $this->mockSocialiteUser('google', 'google-2fa', $user->email, $user->name, ['email_verified' => true]);

        $this->get(route('auth.social.callback', 'google'))
            ->assertRedirect(route('two-factor.challenge'));

        $this->assertGuest();
        $this->assertSame($user->id, session('two_factor.login.id'));
    }

    public function test_authenticated_user_can_link_and_unlink_social_account_and_cannot_steal_another_users_link(): void
    {
        $alice = User::factory()->create(['has_password' => true]);
        $bob = User::factory()->create(['has_password' => true]);

        $this->mockSocialiteUser('github', 'gh-alice', 'alice-gh@example.com', 'Alice');

        $this->actingAs($alice)
            ->get(route('auth.social.callback', 'github'))
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHas('status', 'social-account-linked');

        $this->mockSocialiteUser('github', 'gh-alice', 'alice-gh@example.com', 'Alice');

        $this->actingAs($bob)
            ->get(route('auth.social.callback', 'github'))
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHasErrorsIn('socialAccounts', 'oauth');

        $this->actingAs($alice)
            ->delete(route('profile.social.unlink', 'github'))
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHas('status', 'social-account-unlinked');

        $this->assertDatabaseMissing('social_accounts', ['user_id' => $alice->id, 'provider' => 'github']);
    }

    public function test_oauth_only_user_cannot_unlink_sole_provider_until_setting_a_password(): void
    {
        $user = User::factory()->create(['has_password' => false]);

        SocialAccount::create([
            'user_id' => $user->id,
            'provider' => 'google',
            'provider_id' => 'google-only',
            'provider_email' => $user->email,
        ]);

        $this->actingAs($user)
            ->delete(route('profile.social.unlink', 'google'))
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHasErrorsIn('socialAccounts', 'oauth');

        $this->assertDatabaseHas('social_accounts', ['user_id' => $user->id, 'provider' => 'google']);

        // Setting a local password without current_password succeeds and enables unlinking.
        $this->actingAs($user)
            ->from(route('profile.edit'))
            ->put(route('password.update'), [
                'password' => 'new-strong-password',
                'password_confirmation' => 'new-strong-password',
            ])
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHasNoErrors();

        $user->refresh();
        $this->assertTrue($user->has_password);
        $this->assertTrue(Hash::check('new-strong-password', $user->password));

        $this->actingAs($user)
            ->delete(route('profile.social.unlink', 'google'))
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHas('status', 'social-account-unlinked');

        $this->assertDatabaseMissing('social_accounts', ['user_id' => $user->id, 'provider' => 'google']);
    }

    /**
     * @param  array<string, mixed>  $rawUser
     */
    private function mockSocialiteUser(string $provider, string $id, string $email, string $name, array $rawUser = []): void
    {
        $socialUser = Mockery::mock(SocialiteUserContract::class);
        $socialUser->user = $rawUser;
        $socialUser->shouldReceive('getId')->andReturn($id);
        $socialUser->shouldReceive('getEmail')->andReturn($email);
        $socialUser->shouldReceive('getName')->andReturn($name);
        $socialUser->shouldReceive('getNickname')->andReturn(null);
        $socialUser->shouldReceive('getAvatar')->andReturn('https://example.com/avatar.png');

        $driver = Mockery::mock();
        $driver->shouldReceive('user')->once()->andReturn($socialUser);

        Socialite::shouldReceive('driver')
            ->once()
            ->with($provider)
            ->andReturn($driver);
    }
}
