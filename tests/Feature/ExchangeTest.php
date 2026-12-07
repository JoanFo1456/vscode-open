<?php

namespace JoanFo\VscodeOpen\Tests\Feature;

use App\Enums\SubuserPermission;
use App\Models\ActivityLog;
use App\Models\ApiKey;
use App\Models\Server;
use App\Models\Subuser;
use App\Models\User;
use App\Tests\TestCase;
use App\Tests\Traits\Integration\CreatesTestModels;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use JoanFo\VscodeOpen\Providers\VscodeOpenPluginProvider;
use JoanFo\VscodeOpen\Services\OpenCodeService;

class ExchangeTest extends TestCase
{
    use CreatesTestModels;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Plugins are skipped while running tests, so boot ours manually.
        $this->app->register(VscodeOpenPluginProvider::class);
    }

    private function issue(User $user, Server $server): string
    {
        return $this->app->make(OpenCodeService::class)->issue($user, $server);
    }

    private function exchange(string $code, string $server): TestResponse
    {
        return $this->postJson('/vscode-open/exchange', ['code' => $code, 'server' => $server]);
    }

    public function test_the_link_names_the_panel_server_and_a_code_that_is_only_stored_hashed(): void
    {
        config()->set('app.url', 'https://panel.example.com/');
        [$user, $server] = $this->generateTestAccount();

        $link = $this->app->make(OpenCodeService::class)->openUrl($user, $server);

        $this->assertStringStartsWith('vscode://joanfo1456.pelican-servers/open?', $link);
        parse_str((string) parse_url($link, PHP_URL_QUERY), $query);
        $this->assertSame('https://panel.example.com', $query['panel']);
        $this->assertSame($server->uuid, $query['server']);
        $this->assertSame(48, strlen($query['code']));
        $this->assertNull(Cache::get('vscode-open:code:' . $query['code']));
        $this->assertSame(['user_id' => $user->id, 'server_uuid' => $server->uuid], Cache::get(OpenCodeService::cacheKey($query['code'])));
        $this->assertSame(0, ApiKey::count());
    }

    public function test_a_code_is_exchanged_for_a_working_key_and_the_creation_is_logged(): void
    {
        [$user, $server] = $this->generateTestAccount();

        $response = $this->exchange($this->issue($user, $server), $server->uuid)
            ->assertOk()
            ->assertJsonPath('username', $user->username);
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));

        $key = $response->json('api_key');
        $this->assertStringStartsWith('pacc_', $key);
        $stored = ApiKey::findToken($key);
        $this->assertNotNull($stored);
        $this->assertSame($user->id, $stored->user_id);
        $this->assertSame('VS Code', $stored->memo);
        $this->assertSame([], $stored->allowed_ips);

        $log = ActivityLog::where('event', 'user:api-key.create')->sole();
        $this->assertSame($user->id, $log->actor_id);
        $this->assertSame($stored->identifier, $log->properties['identifier']);
        $this->assertStringNotContainsString(substr($key, 16), json_encode($log->toArray()));
    }

    public function test_a_code_works_once(): void
    {
        [$user, $server] = $this->generateTestAccount();
        $code = $this->issue($user, $server);

        $this->exchange($code, $server->uuid)->assertOk();
        $this->exchange($code, $server->uuid)->assertForbidden();

        $this->assertSame(1, ApiKey::count());
    }

    public function test_a_code_expires_after_a_minute(): void
    {
        [$user, $server] = $this->generateTestAccount();
        $code = $this->issue($user, $server);

        $this->travel(61)->seconds();

        $this->exchange($code, $server->uuid)->assertForbidden();
        $this->assertSame(0, ApiKey::count());
    }

    public function test_wrong_and_malformed_codes_are_rejected(): void
    {
        [$user, $server] = $this->generateTestAccount();
        $this->issue($user, $server);

        $this->exchange(str_repeat('a', 48), $server->uuid)->assertForbidden();
        $this->exchange('short', $server->uuid)->assertStatus(422);
        $this->postJson('/vscode-open/exchange', ['code' => ['a'], 'server' => $server->uuid])->assertStatus(422);
        $this->assertSame(0, ApiKey::count());
    }

    public function test_a_code_is_bound_to_its_server_and_used_up_by_a_mismatch(): void
    {
        [$user, $server] = $this->generateTestAccount();
        $other = $this->createServerModel(['owner_id' => $user->id]);
        $code = $this->issue($user, $server);

        $this->exchange($code, $other->uuid)->assertForbidden();
        $this->exchange($code, $server->uuid)->assertForbidden();
    }

    public function test_an_unrelated_user_gets_nothing(): void
    {
        [, $server] = $this->generateTestAccount();
        $stranger = User::factory()->create();

        $this->exchange($this->issue($stranger, $server), $server->uuid)->assertForbidden();
        $this->assertSame(0, ApiKey::count());
    }

    public function test_access_lost_after_issuing_is_rejected(): void
    {
        [$user, $server] = $this->generateTestAccount([SubuserPermission::FileRead->value]);
        $code = $this->issue($user, $server);

        Subuser::where('user_id', $user->id)->delete();

        $this->exchange($code, $server->uuid)->assertForbidden();
        $this->assertSame(0, ApiKey::count());
    }

    public function test_a_removed_user_is_rejected(): void
    {
        [$user, $server] = $this->generateTestAccount([SubuserPermission::FileRead->value]);
        $code = $this->issue($user, $server);

        Subuser::where('user_id', $user->id)->delete();
        $user->delete();

        $this->exchange($code, $server->uuid)->assertForbidden();
    }

    public function test_the_key_limit_is_respected(): void
    {
        config()->set('panel.api.key_limit', 1);
        [$user, $server] = $this->generateTestAccount();
        $user->createToken('existing', []);

        $this->exchange($this->issue($user, $server), $server->uuid)
            ->assertStatus(400)
            ->assertJsonPath('errors.0.detail', fn (string $detail) => str_contains($detail, 'limit'));
        $this->assertSame(1, ApiKey::count());
    }

    public function test_hitting_the_key_limit_does_not_use_up_the_code(): void
    {
        config()->set('panel.api.key_limit', 1);
        [$user, $server] = $this->generateTestAccount();
        $user->createToken('existing', []);
        $code = $this->issue($user, $server);

        $this->exchange($code, $server->uuid)->assertStatus(400);
        ApiKey::query()->delete();

        $this->exchange($code, $server->uuid)->assertOk();
    }

    public function test_the_memo_names_the_device(): void
    {
        [$user, $server] = $this->generateTestAccount();

        $key = $this->postJson('/vscode-open/exchange', ['code' => $this->issue($user, $server), 'server' => $server->uuid, 'device' => 'DESKTOP-1.lan'])
            ->assertOk()->json('api_key');

        $this->assertSame('VS Code (DESKTOP-1.lan)', ApiKey::findToken($key)->memo);
    }

    public function test_a_bad_device_label_is_rejected_without_using_up_the_code(): void
    {
        [$user, $server] = $this->generateTestAccount();
        $code = $this->issue($user, $server);

        foreach (['me@example.com', str_repeat('a', 65), "a\nb", '<b>', ['x']] as $device) {
            $this->postJson('/vscode-open/exchange', ['code' => $code, 'server' => $server->uuid, 'device' => $device])->assertStatus(422);
        }

        $this->assertSame(0, ApiKey::count());
        $this->exchange($code, $server->uuid)->assertOk();
    }

    public function test_the_endpoint_is_throttled_and_has_no_session_or_csrf_middleware(): void
    {
        [, $server] = $this->generateTestAccount();

        for ($i = 0; $i < 10; $i++) {
            $this->exchange(str_repeat('a', 48), $server->uuid)->assertForbidden();
        }
        $this->exchange(str_repeat('a', 48), $server->uuid)->assertTooManyRequests();

        Route::getRoutes()->refreshNameLookups();
        $middleware = Route::getRoutes()->getByName('vscode-open.exchange')->gatherMiddleware();
        $this->assertContains('throttle:10,1,vscode-open', $middleware);
        $this->assertNotContains('web', $middleware);
        $this->assertNotContains('api', $middleware);
    }
}
