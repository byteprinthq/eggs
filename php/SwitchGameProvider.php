<?php

declare(strict_types=1);

namespace SwitchGame;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Event;
use Illuminate\Translation\FileLoader;
use Pterodactyl\Events\Extensions\ExtensionRemoving;
use Pterodactyl\Exceptions\Extensions\InvalidExtensionException;
use Pterodactyl\Extensions\ExtensionProvider;
use Pterodactyl\Models\Server;
use Pterodactyl\Services\Extensions\ExtensionSettingsDefinition;
use SwitchGame\Closed\Door;
use SwitchGame\Closed\Still;

final class SwitchGameProvider extends ExtensionProvider
{
    public function boot(): void
    {
        $this->loadExtensionTranslations();
        // The sentences for the activity log of the panel, which only reads its own files.
        $loader = $this->app->make('translator')->getLoader();
        if ($loader instanceof FileLoader) {
            $loader->addPath($this->extensionPath('resources', 'activity'));
        }
        $this->registerSettings(new ExtensionSettingsDefinition($this->settings(), Rules::form()));
        $this->registerFields(Server::class, ServerFields::class);
        $this->registerPermissions((string) trans('ext-eggs::settings.rights'), [
            'view' => (string) trans('ext-eggs::settings.right_view'),
            'switch' => (string) trans('ext-eggs::settings.right_switch'),
            'delete' => (string) trans('ext-eggs::settings.right_delete'),
        ]);
        // Only for our own addresses: routes nobody asks for make every page of the panel slower.
        if (OwnRoutes::needed($this->id())) {
            $this->registerApiRoutes();
        }
        // Only when something lost its worker: a panel where nothing is being changed runs nothing.
        $this->registerSchedule(fn (Schedule $schedule) => $schedule->call(Work::wake(...))->everyMinute()->name('eggs:wake')->withoutOverlapping(5)->when(Work::lost(...)));

        // After every other extension has started, so that ours stands in front: one that moves deleted files into a trash would take the folder along.
        $this->app->booted(function (): void {
            foreach (Door::ACTIONS as $action) {
                $this->wrapAction($action, fn (object $inner): object => Door::around($action, $inner));
            }
            foreach (Still::ACTIONS as $action) {
                $this->wrapAction($action, fn (object $inner): object => Still::around($action, $inner));
            }
        });
        Event::listen(RouteMatched::class, Door::download(...));
        $this->app->make(Router::class)->pushMiddlewareToGroup('client-api', Still::class);
        Event::listen(ExtensionRemoving::class, $this->leave(...));
    }

    /** Nothing of ours stays on the panel. A change in the middle has the files of somebody in a folder only we know to bring back, so it is waited for. */
    private function leave(ExtensionRemoving $event): void
    {
        if ($event->manifest->id !== $this->id()) {
            return;
        }
        $running = Change::query()->where('status', 'running')->count();
        throw_if($running > 0, InvalidExtensionException::class, trans_choice('ext-eggs::settings.removing', $running, ['count' => $running]));
        rescue(fn () => $this->app->make('migrator')->reset([$this->extensionPath('database', 'migrations')]));
    }
}
