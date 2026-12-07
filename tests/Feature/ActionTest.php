<?php

namespace JoanFo\VscodeOpen\Tests\Feature;

use App\Filament\Server\Resources\Files\Pages\ListFiles;
use App\Filament\Server\Pages\Console;
use App\Models\User;
use App\Tests\TestCase;
use App\Tests\Traits\Integration\CreatesTestModels;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use JoanFo\VscodeOpen\OpenInVsCodeAction;
use JoanFo\VscodeOpen\Providers\VscodeOpenPluginProvider;
use ReflectionMethod;

class ActionTest extends TestCase
{
    use CreatesTestModels;
    use RefreshDatabase;

    public function test_the_button_is_added_to_the_console_and_file_pages(): void
    {
        $this->app->register(VscodeOpenPluginProvider::class);

        foreach ([Console::class, ListFiles::class] as $page) {
            $names = array_map(
                fn ($action) => method_exists($action, 'getName') ? $action->getName() : null,
                (new ReflectionMethod($page, 'getHeaderActions'))->invoke(new $page()),
            );
            $this->assertContains('openInVsCode', $names, $page);
        }
    }

    public function test_the_button_only_shows_to_users_who_can_access_the_server(): void
    {
        [$user, $server] = $this->generateTestAccount();
        Filament::setCurrentPanel(Filament::getPanel('server'));
        Filament::setTenant($server, true);

        $this->actingAs($user);
        $this->assertTrue(OpenInVsCodeAction::make()->isVisible());

        $this->actingAs(User::factory()->create());
        $this->assertFalse(OpenInVsCodeAction::make()->isVisible());
    }
}
