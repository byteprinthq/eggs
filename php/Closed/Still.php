<?php

declare(strict_types=1);

namespace SwitchGame\Closed;

use Closure;
use Illuminate\Http\Request;
use Pterodactyl\Contracts\Backups\InitiatesBackups;
use Pterodactyl\Contracts\Backups\RestoresBackups;
use Pterodactyl\Contracts\Schedules\ProcessesSchedules;
use Pterodactyl\Contracts\Servers\ChangesServerEgg;
use Pterodactyl\Contracts\Servers\ReinstallsServers;
use Pterodactyl\Contracts\Servers\SendsServerPower;
use Pterodactyl\Contracts\Servers\UpdatesServerDockerImage;
use Pterodactyl\Contracts\Servers\UpdatesServerStartup;
use Pterodactyl\Contracts\Servers\UpdatesServerVariable;
use Pterodactyl\Contracts\Transfers\InitiatesTransfers;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Models\Backup;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\Schedule;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\ServerTransfer;
use Pterodactyl\Models\User;
use SwitchGame\Change;

/**
 * While the game of a server changes, nothing else may move its files or start it. The panel's own way of saying so, a status, would end the change's
 * own steps too, so everything that could disturb is refused here, with a sentence. The console sends start and stop to the node directly and SFTP never
 * asks the panel: those the steps have to bear.
 */
final class Still
{
    public const array ACTIONS = [
        InitiatesBackups::class, RestoresBackups::class, ProcessesSchedules::class, ChangesServerEgg::class, ReinstallsServers::class, SendsServerPower::class,
        UpdatesServerDockerImage::class, UpdatesServerStartup::class, UpdatesServerVariable::class, InitiatesTransfers::class,
    ];

    /** Parts of a server's address under which something changes. Our own page checks for itself. */
    private const string ROUTES = '#^api/client/servers/\{server\}/(command|power|files|backups|startup|network|settings/(reinstall|docker-image)|schedules/\{schedule\}/execute|extensions/(?!eggs(/|$)))#';

    /** The steps of a change are at work: what they ask for is not refused. */
    private static int $ours = 0;

    /**
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    public static function ours(Closure $work): mixed
    {
        self::$ours++;
        try {
            return $work();
        } finally {
            self::$ours--;
        }
    }

    public static function check(Server $server): void
    {
        throw_if(self::$ours === 0 && Change::runningOn($server) !== null, DisplayException::class, (string) trans('ext-eggs::settings.still', [], request()->user()?->language));
    }

    public function handle(Request $request, Closure $next): mixed
    {
        $server = $request->route()?->parameter('server');
        $user = $request->user();
        // An address for uploads is asked for with GET.
        if ($server instanceof Server && $user instanceof User && (! $request->isMethodSafe() || str_ends_with($request->route()->uri(), '/files/upload'))
            && preg_match(self::ROUTES, $request->route()->uri()) === 1
            // Strangers are sent away by the panel after this, and learn nothing here.
            && ($user->root_admin || $user->id === $server->owner_id || $server->subusers->contains('user_id', $user->id))) {
            self::check($server);
        }

        return $next($request);
    }

    public static function around(string $action, object $inner): object
    {
        return match ($action) {
            InitiatesBackups::class => new class($inner) implements InitiatesBackups
            {
                public function __construct(private InitiatesBackups $inner) {}

                public function setIsLocked(bool $isLocked): self
                {
                    $this->inner->setIsLocked($isLocked);

                    return $this;
                }

                public function setIgnoredFiles(?array $ignored): self
                {
                    $this->inner->setIgnoredFiles($ignored);

                    return $this;
                }

                public function initiate(Server $server, ?string $name = null, bool $override = false): Backup
                {
                    Still::check($server);

                    return $this->inner->initiate($server, $name, $override);
                }
            },
            RestoresBackups::class => new readonly class($inner) implements RestoresBackups
            {
                public function __construct(private RestoresBackups $inner) {}

                public function restore(Server $server, Backup $backup, User $user, bool $truncate): void
                {
                    Still::check($server);
                    $this->inner->restore($server, $backup, $user, $truncate);
                }
            },
            ProcessesSchedules::class => new readonly class($inner) implements ProcessesSchedules
            {
                public function __construct(private ProcessesSchedules $inner) {}

                public function process(Schedule $schedule, bool $now = false): void
                {
                    if (! $now && Change::runningOn($schedule->server) !== null) {
                        // Its time has come and stays: the panel looks again every minute, and it runs right after the change.
                        return;
                    }
                    Still::check($schedule->server);
                    $this->inner->process($schedule, $now);
                }
            },
            ChangesServerEgg::class => new readonly class($inner) implements ChangesServerEgg
            {
                public function __construct(private ChangesServerEgg $inner) {}

                public function change(Server $server, Egg $egg, bool $keepVariables = false): Server
                {
                    Still::check($server);

                    return $this->inner->change($server, $egg, $keepVariables);
                }
            },
            ReinstallsServers::class => new readonly class($inner) implements ReinstallsServers
            {
                public function __construct(private ReinstallsServers $inner) {}

                public function reinstall(Server $server): Server
                {
                    Still::check($server);

                    return $this->inner->reinstall($server);
                }
            },
            SendsServerPower::class => new readonly class($inner) implements SendsServerPower
            {
                public function __construct(private SendsServerPower $inner) {}

                public function send(Server $server, string $signal): void
                {
                    Still::check($server);
                    $this->inner->send($server, $signal);
                }
            },
            UpdatesServerDockerImage::class => new readonly class($inner) implements UpdatesServerDockerImage
            {
                public function __construct(private UpdatesServerDockerImage $inner) {}

                public function update(Server $server, string $image): Server
                {
                    Still::check($server);

                    return $this->inner->update($server, $image);
                }
            },
            UpdatesServerStartup::class => new readonly class($inner) implements UpdatesServerStartup
            {
                public function __construct(private UpdatesServerStartup $inner) {}

                public function update(Server $server, array $input, int $userLevel = User::USER_LEVEL_USER): Server
                {
                    Still::check($server);

                    return $this->inner->update($server, $input, $userLevel);
                }
            },
            UpdatesServerVariable::class => new readonly class($inner) implements UpdatesServerVariable
            {
                public function __construct(private UpdatesServerVariable $inner) {}

                public function update(Server $server, int $variableId, string $value): void
                {
                    Still::check($server);
                    $this->inner->update($server, $variableId, $value);
                }
            },
            InitiatesTransfers::class => new readonly class($inner) implements InitiatesTransfers
            {
                public function __construct(private InitiatesTransfers $inner) {}

                public function initiate(Server $server, Node $node, int $allocationId, array $additionalAllocations): ServerTransfer
                {
                    Still::check($server);

                    return $this->inner->initiate($server, $node, $allocationId, $additionalAllocations);
                }
            },
        };
    }
}
