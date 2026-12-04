<?php

namespace Tests\Feature;

use App\Models\Transaction;
use App\Models\User;
use App\Services\Telegram\TelegramBotService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_mobile_navigation_menu_is_scrollable_and_contains_profile_and_logout(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk();

        $html = $response->getContent();
        $this->assertNotFalse($html);

        $mobileStart = strpos($html, 'id="mobile-nav-menu"');
        $this->assertNotFalse($mobileStart);

        $mobileEnd = strpos($html, '</nav>', $mobileStart);
        $this->assertNotFalse($mobileEnd);

        $mobileNav = substr($html, $mobileStart, $mobileEnd - $mobileStart);

        $this->assertStringContainsString('overflow-y-auto', $mobileNav);
        $this->assertStringContainsString('max-h-[calc(100dvh-4rem)]', $mobileNav);
        $this->assertStringContainsString(route('profile.edit'), $mobileNav);
        $this->assertStringContainsString(route('logout'), $mobileNav);
        $this->assertStringContainsString('Account', $mobileNav);
    }

    public function test_user_cannot_remap_or_import_another_users_staged_upload(): void
    {
        config(['finance.base_currency' => 'CNY']);
        Storage::fake('local');

        $owner = User::factory()->create();
        $attacker = User::factory()->create();

        $csv = UploadedFile::fake()->createWithContent(
            'statement.csv',
            "Date,Amount,Type,Note\n2026-10-01,25.00,expense,Lunch\n",
        );

        $key = $this->actingAs($owner)
            ->post(route('transaction-imports.preview'), ['file' => $csv])
            ->assertOk()
            ->json('upload_key');

        $this->actingAs($attacker)
            ->post(route('transaction-imports.remap'), [
                'upload_key' => $key,
                'mapping' => ['date' => 'Date', 'amount' => 'Amount'],
            ])
            ->assertStatus(410);

        $this->actingAs($attacker)
            ->from(route('transaction-imports.create'))
            ->post(route('transaction-imports.store'), ['upload_key' => $key])
            ->assertRedirect(route('transaction-imports.create'))
            ->assertSessionHasErrors('file');

        $this->assertSame(0, Transaction::where('user_id', $attacker->id)->count());

        // Owner's staged upload must remain intact and importable.
        $this->actingAs($owner)
            ->post(route('transaction-imports.store'), ['upload_key' => $key])
            ->assertRedirect(route('transactions.index'));

        $this->assertSame(1, Transaction::where('user_id', $owner->id)->count());
    }

    public function test_path_traversal_upload_keys_are_rejected_without_filesystem_leakage(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('transaction-imports.remap'), [
                'upload_key' => '../../.env',
                'mapping' => ['date' => 'Date', 'amount' => 'Amount'],
            ])
            ->assertStatus(410);

        $this->actingAs($user)
            ->from(route('transaction-imports.create'))
            ->post(route('transaction-imports.store'), ['upload_key' => '../../.env'])
            ->assertRedirect(route('transaction-imports.create'))
            ->assertSessionHasErrors('file');
    }

    public function test_csv_import_preview_escapes_dynamic_html_and_avoids_raw_error_inner_html(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->get(route('transaction-imports.create'))
            ->assertOk();

        $response->assertSee('function escapeHtml(', false);
        $response->assertDontSee('result.innerHTML = `<div', false);
    }

    public function test_locale_redirect_rejects_backslash_and_non_http_schemes(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->from(route('transactions.index'))
            ->put(route('locale.update', 'id'), ['redirect' => '/\\evil.test'])
            ->assertRedirect(route('transactions.index'));

        $this->actingAs($user)
            ->from(route('transactions.index'))
            ->put(route('locale.update', 'id'), ['redirect' => 'javascript://localhost/alert(1)'])
            ->assertRedirect(route('transactions.index'));
    }

    public function test_telegram_webhook_fails_closed_in_production_when_secret_is_missing(): void
    {
        Config::set('services.telegram.webhook_secret', '');

        $this->app->detectEnvironment(fn (): string => 'production');

        $this->postJson(route('telegram.webhook'), [
            'update_id' => 9999,
            'message' => ['message_id' => 1, 'chat' => ['id' => 12345, 'type' => 'private'], 'text' => '/start'],
        ])->assertStatus(503);
    }

    public function test_telegram_mini_app_init_data_requires_valid_non_future_auth_date(): void
    {
        $botToken = '123456789:ABCdefGhIJKlmNoPQRsTUVwxyZ';
        $service = new TelegramBotService($botToken, 'FinanceTrackerBot', 'secret');

        $this->assertNull($service->verifyMiniAppInitData($this->signInitData([
            'user' => json_encode(['id' => 12345], JSON_THROW_ON_ERROR),
        ], $botToken)));

        $this->assertNull($service->verifyMiniAppInitData($this->signInitData([
            'auth_date' => (string) (time() + 900),
            'user' => json_encode(['id' => 12345], JSON_THROW_ON_ERROR),
        ], $botToken)));

        $verified = $service->verifyMiniAppInitData($this->signInitData([
            'auth_date' => (string) time(),
            'user' => json_encode(['id' => 12345], JSON_THROW_ON_ERROR),
        ], $botToken));

        $this->assertIsArray($verified);
        $this->assertSame(12345, $verified['user_data']['id'] ?? null);
    }

    /**
     * @param  array<string, string>  $params
     */
    private function signInitData(array $params, string $botToken): string
    {
        ksort($params);
        $pieces = [];
        foreach ($params as $key => $value) {
            $pieces[] = "{$key}={$value}";
        }

        $secretKey = hash_hmac('sha256', $botToken, 'WebAppData', true);
        $params['hash'] = hash_hmac('sha256', implode("\n", $pieces), $secretKey);

        return http_build_query($params);
    }
}
