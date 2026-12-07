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

    /**
     * The vscode:// address handled by the Pelican Servers extension.
     *
     * @param  ?string  $file  a file to open after the server folder
     * @param  ?string  $folder  a folder to show
     */
    public function openUrl(User $user, Server $server, ?string $file = null, ?string $folder = null): string
    {
        // Base64url, because VS Code decodes the query before the extension splits it, which would break names with "&" or "+".
        $paths = array_filter([
            'file' => trim((string) $file, '/'),
            'folder' => trim((string) $folder, '/'),
        ], fn (string $path) => $path !== '');
        $paths = array_map(fn (string $path) => rtrim(strtr(base64_encode($path), '+/', '-_'), '='), $paths);

        return 'vscode://joanfo1456.pelican-servers/open?' . http_build_query([
            'panel' => rtrim((string) config('app.url'), '/'),
            'server' => $server->uuid,
            'code' => $this->issue($user, $server),
        ] + $paths, '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Looks at a code without using it up.
     *
     * @return array{user_id: int, server_uuid: string}|null
     */
    public function peek(string $code): ?array
    {
        return Cache::get(self::cacheKey($code));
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
