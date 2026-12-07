<?php

namespace JoanFo\VscodeOpen;

use App\Filament\Server\Resources\Files\Pages\ListFiles;

use function Livewire\on;

/**
 * Puts the button into the file list's toolbar, next to New file, New folder and Upload.
 *
 * The page defines that toolbar itself and offers no extension point, so the action is added to the
 * built table: before rendering, and before a call so that clicking it can be resolved.
 */
class FileToolbar
{
    public static function register(): void
    {
        $add = function (object $component): void {
            if (!$component instanceof ListFiles) {
                return;
            }

            $table = $component->getTable();

            if (!array_key_exists(OpenInVsCodeAction::NAME, $table->getFlatActions())) {
                $table->pushToolbarActions([
                    OpenInVsCodeAction::make()->hiddenLabel()->tooltip('Open in VS Code')->color('primary'),
                ]);
            }
        };

        on('render', $add);
        on('call', $add);
    }
}
