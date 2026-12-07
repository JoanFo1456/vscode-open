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

        if (!is_string($code) || strlen($code) !== OpenCodeService::CODE_LENGTH || !is_string($uuid)) {
            return $this->error('The request is not valid.', 422);
        }

        $grant = $codes->redeem($code);
        $user = $grant ? User::find($grant['user_id']) : null;
        $server = $grant && hash_equals($grant['server_uuid'], $uuid) ? Server::where('uuid', $uuid)->first() : null;

        // One answer for every failure, so nothing can be learned about codes, users or servers.
        if (!$user || !$server || !$user->canAccessTenant($server)) {
            return $this->error('This link is no longer valid. Click "Open in VS Code" in the panel again.', 403);
        }

        if ($user->apiKeys()->count() >= config('panel.api.key_limit')) {
            return $this->error('You have reached the account limit for number of API keys. Delete one in your profile and try again.', 400);
        }

        $token = $user->createToken('VS Code', []);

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
