<?php

namespace JoanFo\VscodeOpen;

use Filament\Contracts\Plugin;
use Filament\Panel;

class VscodeOpenPlugin implements Plugin
{
    public function getId(): string
    {
        return 'vscode-open';
    }

    // The buttons are registered once by the service provider; header actions are static.
    public function register(Panel $panel): void {}

    public function boot(Panel $panel): void {}
}
