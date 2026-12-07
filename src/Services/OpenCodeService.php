<?php

namespace JoanFo\VscodeOpen\Services;

use App\Models\Server;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * One-time codes that let the VS Code extension obtain an API key.
 * Only a hash of each code is stored.
 */
class OpenCodeService
{
    public const TTL_SECONDS = 60;

    public const CODE_LENGTH = 48;

    public function issue(User $user, Server $server): string
    {
        $code = Str::random(self::CODE_LENGTH);

        Cache::put(self::cacheKey($code), ['user_id' => $user->id, 'server_uuid' => $server->uuid], now()->addSeconds(self::TTL_SECONDS));

        return $code;
    }

    /** The vscode:// address handled by the Pelican Servers extension. */
    public function link(User $user, Server $server): string
    {
        return 'vscode://joanfo.pelican-servers/open?' . http_build_query([
            'panel' => rtrim((string) config('app.url'), '/'),
            'server' => $server->uuid,
            'code' => $this->issue($user, $server),
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Uses up a code. The lock makes sure that only one of several simultaneous requests gets it.
     *
     * @return array{user_id: int, server_uuid: string}|null
     */
    public function redeem(string $code): ?array
    {
        $key = self::cacheKey($code);

        return Cache::lock("$key:lock", 10)->get(fn () => Cache::pull($key)) ?: null;
    }

    public static function cacheKey(string $code): string
    {
        return 'vscode-open:code:' . hash('sha256', $code);
    }
}
