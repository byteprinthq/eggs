<?php

declare(strict_types=1);

namespace SwitchGame;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Pterodactyl\Contracts\Servers\ReadsServerState;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;
use Pterodactyl\Models\Backup;
use Pterodactyl\Models\Schedule;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/** What a change would do, before it does it, and everything that speaks against it. */
final readonly class Plan
{
    private const int MB = 1024 * 1024;

    /**
     * The tables of our other extensions that move files of a server or start and stop it: whose they are and what they call a job that
     * is at work. Factorio calls the column "state" (running, done, failed, undone, halted: only running is at work) and notes the last
     * sign of life in "beat", as a number of seconds.
     */
    private const array OTHERS = [
        'versions_changes' => ['versions', ['running']], 'worldx_jobs' => ['worlds', ['running']], 'rusttools_wipes' => ['rusttools', ['running']],
        'impo_imports' => ['importer', ['running']], 'market_changes' => ['market', ['reading', 'waiting', 'running', 'undoing']], 'bakplus_runs' => ['backups-plus', ['waiting', 'running']],
        'tplx_jobs' => ['templates', ['running']], 'savex_jobs' => ['saves', ['running']], 'factorio_changes' => ['factorio', ['running'], 'state', 'beat'],
    ];

    public function __construct(private ReadsServerState $state) {}

    /** @return array<string, mixed> */
    public function switch(Server $server, User $user, Game $game): array
    {
        $egg = $game->egg;
        $stops = [];
        if ($server->memory > 0 && $game->memory > $server->memory) {
            $stops[] = 'memory';
        }
        if (Variables::missing($egg, $game) !== [] || (array) $egg->docker_images === []) {
            $stops[] = 'incomplete';
        }
        if ($server->skip_scripts) {
            $stops[] = 'scripts';
        }
        $ports = Ports::plan($server, $game->ports, Kept::current($server)?->ports ?? []);

        return $this->finish($server, $user, $ports, $stops, ['settings.reinstall'], $game->disk * self::MB, null) + [
            'to' => ['name' => $game->called()] + $game->look(),
            'found' => null, 'replaced' => [],
            'images' => array_map(strval(...), array_keys((array) $egg->docker_images)),
            'variables' => Variables::form($egg, $game),
            'same' => Offers::same($server->egg, $egg),
            'memory' => $game->memory,
            'install' => $game->install,
        ];
    }

    /** @return array<string, mixed> */
    public function back(Server $server, User $user, Kept $kept): array
    {
        $needs = array_map(fn (array $port): array => ['name' => $port['name'], 'variable' => $port['variable'], 'offset' => $port['offset']], $kept->ports);
        $ports = Ports::plan($server, $needs, Kept::current($server)?->ports ?? [], array_column($kept->ports, 'id'));
        $game = Game::query()->with('egg')->where('egg_id', $kept->egg_id)->first();
        $files = new ServerFiles($server);
        try {
            $there = $files->has($kept->folder());
            $stock = $there ? Stock::unpack($kept->stock) : null;
            $found = $stock === null ? null : Stock::compare($files, $kept->folder(), $stock, 40);
        } catch (DaemonConnectionException) {
            throw new Refused('node');
        }

        return $this->finish($server, $user, $ports, $there ? [] : ['files_gone'], [], 0, $kept) + [
            // What is in its folder is not what was put away. It can come back all the same, if the person says so.
            'found' => $found,
            'replaced' => $kept->returns($user)['replaced'],
            'to' => ['name' => $kept->name] + ($game?->look() ?? ['drawing' => Game::drawingFor((int) $kept->egg_id), 'picture' => null]),
            'images' => [], 'variables' => [], 'same' => false, 'memory' => 0,
        ];
    }

    /**
     * How full the disk is and how much of that are games that wait. Null: not known. A node that has not counted yet says 0, so then it is added up here.
     *
     * @return array{limit: int, used: int|null, kept: int|null, now: int|null, running: bool} bytes
     */
    public function room(Server $server): array
    {
        try {
            // The panel remembers it for 20 seconds. What is decided here needs what is true now.
            Cache::forget("resources:$server->uuid");
            $live = $this->state->read($server);
            // The panel's word for a node that said nothing about it.
            throw_if($live->state === 'stopped', Refused::class, 'node');
            $files = new ServerFiles($server);
            $used = $live->diskBytes > 0 ? $live->diskBytes : self::added($files, '');
            foreach (Kept::of($server, 'kept', 'leaving')->whereNull('size')->limit(3)->get() as $one) {
                $one->forceFill(['size' => $files->has($one->folder()) ? self::added($files, $one->folder()) : 0])->save();
            }
            $all = Kept::of($server, 'kept', 'leaving')->pluck('size');
            $kept = $all->containsStrict(null) ? null : (int) $all->sum();
            // The node measures every few minutes only. Less than the kept games alone is a number from before.
            if ($used !== null && $kept !== null && $used < $kept) {
                $used = self::added($files, '');
            }
        } catch (DaemonConnectionException) {
            throw new Refused('node');
        }

        return [
            'limit' => $server->disk * self::MB, 'used' => $used, 'kept' => $kept, 'now' => $used === null || $kept === null ? null : max(0, $used - $kept),
            'running' => $live->state !== 'offline',
        ];
    }

    private static function added(ServerFiles $files, string $folder): ?int
    {
        $stock = Stock::take($files, $folder, 10);

        return $stock['all'] ? $stock['size'] : null;
    }

    /**
     * @param  array{use: list<array<string, mixed>>, release: list<int>, new: int, stop: string|null}  $ports
     * @param  list<string>  $stops
     * @param  list<string>  $needs
     * @return array<string, mixed>
     */
    private function finish(Server $server, User $user, array $ports, array $stops, array $needs, int $disk, ?Kept $back): array
    {
        if ($ports['stop'] !== null) {
            $stops[] = $ports['stop'];
        }
        if ($server->status !== null || Change::runningOn($server) !== null || self::busy($server) || self::scheduled($server)) {
            $stops[] = 'busy';
        }
        $wait = Change::waits($server);
        if ($wait !== null) {
            $stops[] = 'wait';
        }
        $day = Rules::perDay($server);
        if ($day > 0 && Change::today($server) >= $day) {
            $stops[] = 'today';
        }
        $room = $this->room($server);
        $needs = ['file.update', 'startup.update', ...$needs];
        if ($room['running']) {
            $needs[] = 'control.stop';
        }
        if ($ports['new'] > 0) {
            $needs[] = 'allocation.create';
        }
        if ($ports['release'] !== []) {
            $needs[] = 'allocation.delete';
        }
        // Null: it fits. What is not known is not nothing, so then it is not said to fit.
        $fits = fn (?int $goes): ?string => match (true) {
            $room['limit'] === 0 => null,
            $room['used'] === null || $goes === null => 'size',
            default => $room['used'] - $goes + $disk <= $room['limit'] ? null : 'disk',
        };
        $keep = Rules::keep($server);
        $kept = Kept::of($server, 'kept')->when($back !== null, fn ($query) => $query->whereKeyNot($back->id))->count();
        $may = fn (string $right): bool => $user->can($right, $server);
        $roomy = $fits($room['now']);

        return [
            'from' => self::nameOf($server),
            'running' => $room['running'],
            'can_start' => $may('control.start'),
            'disk' => array_diff_key($room, ['running' => 0]) + ['needs' => $disk],
            // Null: it can be chosen. A word: why not.
            'files' => [
                'keep' => $keep === 0 ? 'none' : ($kept >= $keep ? 'full' : $fits(0)),
                'backup' => $may('file.delete') ? $this->backup($server, $user) ?? $roomy : 'right',
                'empty' => $may('file.delete') ? $roomy : 'right',
            ],
            'keep' => $keep,
            'stays' => $this->stays($server),
            'ports' => [
                'use' => array_map(fn (array $port): array => array_intersect_key($port, ['port' => 0, 'name' => 0]) + ['new' => ! in_array($port['id'], $server->allocations->modelKeys(), true)], $ports['use']),
                'back' => $server->allocations->whereIn('id', $ports['release'])->pluck('port')->values()->all(),
            ],
            'schedules' => Schedule::query()->where('server_id', $server->id)->where('is_active', true)->count(),
            'stops' => array_values(array_unique($stops)),
            // For the sentence about the number of a day.
            'per_day' => $day,
            'again' => Change::again($server, $day),
            'wait' => $wait,
            'needs' => $needs,
            'rights' => array_values(array_filter($needs, fn (string $right): bool => ! $may($right))),
        ];
    }

    /** What the game now is called: as the owner calls it, else as its egg. */
    public static function nameOf(Server $server): string
    {
        return Kept::current($server)?->name ?? Game::query()->with('egg')->where('egg_id', $server->egg_id)->first()?->called() ?? $server->egg->name;
    }

    /** Why a backup cannot be made first. @return 'right'|'off'|'backups'|'soon'|null */
    private function backup(Server $server, User $user): ?string
    {
        $period = (int) config('backups.throttles.period');
        $recent = Backup::query()->where('server_id', $server->id)->where('created_at', '>=', now()->subSeconds($period))->where(fn ($query) => $query->whereNull('completed_at')->orWhere('is_successful', true))->count();

        return match (true) {
            ! $user->can('backup.create', $server) => 'right',
            (int) $server->backup_limit === 0 => 'off',
            Backup::query()->where('server_id', $server->id)->where(fn ($query) => $query->whereNull('completed_at')->orWhere('is_successful', true))->count() >= $server->backup_limit => 'backups',
            $period > 0 && $recent >= (int) config('backups.throttles.limit') => 'soon',
            default => null,
        };
    }

    /** @return list<string> folders of other extensions on this server: they stay, with what they have of the game that leaves */
    private function stays(Server $server): array
    {
        try {
            return array_values(array_intersect(ServerFiles::theirs(), (new ServerFiles($server))->in('/')));
        } catch (DaemonConnectionException) {
            throw new Refused('node');
        }
    }

    /** Whether somebody else is at work on the files of a server. A change of ours that runs asks this before each step. */
    public static function busy(Server $server, ?Change $change = null): bool
    {
        // An installer of our own is looked after by the steps that wait for it.
        $installs = $server->status === Server::STATUS_INSTALLING && ! ($change !== null && ($change->undoing || $change->step === 'install'));

        return $installs || $server->status === Server::STATUS_RESTORING_BACKUP || $server->transfer !== null || self::elsewhere($server)
            // One that never ended does not count for ever.
            || Backup::query()->where('server_id', $server->id)->whereNull('completed_at')->where('created_at', '>', now()->subHours(6))
                ->when($change?->data['backup'] ?? null, fn ($query, $own) => $query->where('uuid', '!=', $own))
                ->when($change?->step === 'backup', fn ($query) => $query->where('created_at', '<', $change->created_at))->exists();
    }

    /** The tasks of a schedule run one after the other, some of them minutes later, and talk to the node directly. */
    private static function scheduled(Server $server): bool
    {
        return Schedule::query()->where('server_id', $server->id)->where('is_processing', true)->where('updated_at', '>', now()->subHours(3))->exists();
    }

    /**
     * Other extensions of ours that move files of a server or start and stop it. The two must not meet. Each is asked on its own: a
     * table of theirs that is not what it was must never stop a change of game, only that one cannot be asked then. A question that
     * fails on a table that is as expected counts as busy: nobody knows then, and a change writes.
     */
    private static function elsewhere(Server $server): bool
    {
        foreach (self::OTHERS as $table => $other) {
            [$extension, $states] = $other;
            $state = $other[2] ?? 'status';
            $sign = $other[3] ?? 'updated_at';
            try {
                if (! Schema::hasTable($table)) {
                    // Without that extension this is how it should be.
                    if (is_dir(base_path("extensions/$extension"))) {
                        self::cannotAsk($table, 'the table is not there');
                    }

                    continue;
                }
                $by = $table === 'bakplus_runs' ? 'uuid' : 'server_id';
                if (! Schema::hasColumns($table, [$by, $state, $sign])) {
                    self::cannotAsk($table, 'its columns are not as expected');

                    continue;
                }
                // One that never ended does not count for ever.
                if (DB::table($table)->where($by, $by === 'uuid' ? $server->uuid : $server->id)
                    ->whereIn($state, $states)->where($sign, '>', $sign === 'beat' ? time() - 3 * 3600 : now()->subHours(3))->exists()) {
                    return true;
                }
            } catch (\Throwable $problem) {
                // A lock, a time limit, a lost line.
                self::cannotAsk($table, $problem->getMessage());

                return true;
            }
        }

        return false;
    }

    /** Said in the panel's log once a day, not at every look. */
    private static function cannotAsk(string $table, string $why): void
    {
        if (Cache::add("eggsx:cannot-ask:$table", true, 86400)) {
            Log::warning("Switch Game cannot ask whether another extension is at work on a server: $table.", ['why' => $why]);
        }
    }
}
