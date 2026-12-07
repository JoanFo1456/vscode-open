<?php

namespace JoanFo\VscodeOpen\Http\Controllers;

use App\Facades\Activity;
use App\Models\Server;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use JoanFo\VscodeOpen\Services\OpenCodeService;

class ExchangeController
{
    public function __invoke(Request $request, OpenCodeService $codes): JsonResponse
    {
        $code = $request->input('code');
        $uuid = $request->input('server');
        $device = $request->input('device');

        if (!is_string($code) || strlen($code) !== OpenCodeService::CODE_LENGTH || !is_string($uuid)) {
            return $this->error('The request is not valid.', 422);
        }

        // The machine name, shown in the key's memo so devices can be told apart.
        if ($device !== null && (!is_string($device) || !preg_match('/\A[A-Za-z0-9 ._-]{1,64}\z/', $device))) {
            return $this->error('The device name is not valid.', 422);
        }

        // Checked before redeeming, so that a full key list does not use up the code.
        $user = $this->authorizedUser($codes->peek($code), $uuid);
        if ($user && $this->atKeyLimit($user)) {
            return $this->limitError();
        }

        $user = $this->authorizedUser($codes->redeem($code), $uuid);

        // One answer for every failure, so nothing can be learned about codes, users or servers.
        if (!$user) {
            return $this->error('This link is no longer valid. Click "Open in VS Code" in the panel again.', 403);
        }

        if ($this->atKeyLimit($user)) {
            return $this->limitError();
        }

        $token = $user->createToken($device === null ? 'VS Code' : "VS Code ($device)", []);

        Activity::event('user:api-key.create')
            ->actor($user)
            ->subject($user)
            ->subject($token->accessToken)
            ->property('identifier', $token->accessToken->identifier)
            ->log();

        return $this->json([
            'api_key' => $token->accessToken->identifier . $token->plainTextToken,
            'username' => $user->username,
        ]);
    }

    /** @param array{user_id: int, server_uuid: string}|null $grant */
    private function authorizedUser(?array $grant, string $uuid): ?User
    {
        if (!$grant || !hash_equals($grant['server_uuid'], $uuid)) {
            return null;
        }

        $user = User::find($grant['user_id']);
        $server = Server::where('uuid', $uuid)->first();

        return $user && $server && $user->canAccessTenant($server) ? $user : null;
    }

    private function atKeyLimit(User $user): bool
    {
        return $user->apiKeys()->count() >= config('panel.api.key_limit');
    }

    private function limitError(): JsonResponse
    {
        return $this->error('Your account has reached its API key limit. Delete a key under API Keys in your panel profile, then click "Open in VS Code" again.', 400);
    }

    private function error(string $detail, int $status): JsonResponse
    {
        return $this->json(['errors' => [['detail' => $detail]]], $status);
    }

    /** @param array<string, mixed> $data */
    private function json(array $data, int $status = 200): JsonResponse
    {
        return new JsonResponse($data, $status, ['Cache-Control' => 'no-store']);
    }
}
