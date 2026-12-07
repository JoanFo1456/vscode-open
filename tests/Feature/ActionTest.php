<?php

namespace JoanFo\VscodeOpen\Tests\Feature;

use App\Filament\Server\Pages\Console;
use App\Filament\Server\Resources\Files\Pages\EditFiles;
use App\Filament\Server\Resources\Files\Pages\ListFiles;
use App\Models\User;
use App\Tests\TestCase;
use App\Tests\Traits\Integration\CreatesTestModels;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use JoanFo\VscodeOpen\OpenInVsCodeAction;
use JoanFo\VscodeOpen\Providers\VscodeOpenPluginProvider;
use JoanFo\VscodeOpen\Services\OpenCodeService;
use Livewire\Livewire;
use ReflectionMethod;

class ActionTest extends TestCase
{
    use CreatesTestModels;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->register(VscodeOpenPluginProvider::class);
    }

    public function test_the_button_is_added_to_the_console_and_editor_headers(): void
    {
        foreach ([Console::class, EditFiles::class] as $page) {
            $names = array_map(
                fn ($action) => method_exists($action, 'getName') ? $action->getName() : null,
                (new ReflectionMethod($page, 'getHeaderActions'))->invoke(new $page()),
            );
            $this->assertContains('openInVsCode', $names, $page);
        }
    }

    public function test_the_file_list_has_the_button_in_its_toolbar_and_it_carries_the_folder(): void
    {
        [$user, $server] = $this->generateTestAccount();
        Filament::setCurrentPanel(Filament::getPanel('server'));
        Filament::setTenant($server, true);
        $this->actingAs($user);

        $page = Livewire::test(ListFiles::class, ['path' => 'plugins/Essentials']);

        $toolbar = array_map(fn ($action) => method_exists($action, 'getName') ? $action->getName() : null, $page->instance()->getTable()->getToolbarActions());
        $this->assertContains('new_file', $toolbar);
        $this->assertContains('openInVsCode', $toolbar);
        $page->assertSeeHtml('Open in VS Code');

        $page->callAction(TestAction::make('openInVsCode')->table());

        $script = json_encode($page->effects['xjs'] ?? []);
        $this->assertStringContainsString('joanfo1456.pelican-servers', $script);
        $this->assertStringContainsString('folder=' . rtrim(base64_encode('plugins/Essentials'), '='), $script);
    }

    public function test_the_link_carries_a_file_safely(): void
    {
        [$user, $server] = $this->generateTestAccount();

        $link = $this->app->make(OpenCodeService::class)->openUrl($user, $server, file: '/config/a & b+c?.yml');

        parse_str((string) parse_url($link, PHP_URL_QUERY), $query);
        $this->assertSame('config/a & b+c?.yml', base64_decode(strtr($query['file'], '-_', '+/')));
        $this->assertArrayNotHasKey('folder', $query);

        parse_str((string) parse_url($this->app->make(OpenCodeService::class)->openUrl($user, $server, folder: '/'), PHP_URL_QUERY), $query);
        $this->assertArrayNotHasKey('folder', $query);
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
