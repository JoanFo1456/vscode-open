<?php

namespace JoanFo\VscodeOpen;

use App\Models\Server;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Illuminate\Support\Js;
use JoanFo\VscodeOpen\Services\OpenCodeService;
use Livewire\Component;

class OpenInVsCodeAction
{
    public static function make(): Action
    {
        return Action::make('openInVsCode')
            ->label('Open in VS Code')
            ->icon('tabler-brand-vscode')
            ->color('gray')
            ->visible(fn () => self::context() !== null)
            ->action(function (Component $livewire, OpenCodeService $codes) {
                [$user, $server] = self::context() ?? abort(403);

                $livewire->js('window.location.href = ' . Js::from($codes->link($user, $server)));
            });
    }

    /** @return array{User, Server}|null */
    private static function context(): ?array
    {
        $user = user();
        $server = Filament::getTenant();

        return $user && $server instanceof Server && $user->canAccessTenant($server) ? [$user, $server] : null;
    }
}
