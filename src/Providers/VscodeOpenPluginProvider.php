<?php

namespace JoanFo\VscodeOpen\Providers;

use App\Enums\HeaderActionPosition;
use App\Filament\Server\Pages\Console;
use App\Filament\Server\Resources\Files\Pages\EditFiles;
use Filament\Support\Enums\Size;
use Illuminate\Support\ServiceProvider;
use JoanFo\VscodeOpen\FileToolbar;
use JoanFo\VscodeOpen\OpenInVsCodeAction;

class VscodeOpenPluginProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadRoutesFrom(dirname(__DIR__, 2) . '/routes/web.php');

        Console::registerCustomHeaderActions(HeaderActionPosition::Before, OpenInVsCodeAction::make()->size(Size::ExtraLarge));
        EditFiles::registerCustomHeaderActions(HeaderActionPosition::Before, OpenInVsCodeAction::make());
        FileToolbar::register();
    }
}
