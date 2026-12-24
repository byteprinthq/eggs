<?php

declare(strict_types=1);

namespace SwitchGame;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Contracts\Backups\InitiatesBackups;
use Pterodactyl\Contracts\Servers\ChangesServerEgg;
use Pterodactyl\Contracts\Servers\ReinstallsServers;
use Pterodactyl\Contracts\Servers\SendsServerPower;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\Allocation;
use Pterodactyl\Models\Backup;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\ServerVariable;
use RuntimeException;
use SwitchGame\Closed\Still;
use Throwable;

/**
 * The work of a change, step by step. Every step looks at what is there and does only what is missing, so it can run again after an interruption.
 *
 * Whatever is chosen for the old files, they are first put away. Until "settle" everything can be put back, and is when something fails; only
 * there old files are deleted and old ports given back.
 */
final class Steps
{
    private const int NEXT = 0;

    private const int WAIT = 3;

    /** Seconds until a server that does not stop, or a start without an end, is given up. */
    private const int STOP = 180;

    private const int START = 300;

    private const int BACKUP = 4 * 3600;

    /** So often a node that does not answer is asked again before the change is turned around. About half an hour. */
    private const int PATIENCE = 40;

    private Server $server;

    private ServerFiles $files;

    public function __construct(
        private readonly SendsServerPower $power,
        private readonly ReinstallsServers $reinstall,
        private readonly ChangesServerEgg $changeEgg,
        private readonly InitiatesBackups $backups,
    ) {}

    /** @return int seconds to wait before the next step */
    public function run(Change $change): int
    {
        return Still::ours(fn (): int => $this->step($change));
    }

    private function step(Change $change): int
    {
        $server = $change->server();
        if ($server === null) {
            return self::NEXT;
        }
        $this->server = $server;
        $this->files = new ServerFiles($server);
        // What is written down on the way belongs to the person who asked for it.
        if (($user = $change->user()) !== null) {
            Auth::setUser($user);
        }
        try {
            // A worker that dies (out of memory) runs no catch: the try is counted before the work and taken back after it.
            $died = $change->data['died'] ?? 0;
            if ($died >= 3) {
                return $this->died($change);
            }
            $this->remember($change, ['died' => $died + 1]);
            $change->save();
            // Looked at before every step: a restore, a backup or another extension may be at work on the same files since the last one.
            $busy = Plan::busy($server, $change);
            if ($change->undoing) {
                $wait = $change->touched() && $busy ? 15 : $this->undo($change);
                $this->alive($change);

                return $wait;
            }
            if (! $change->settled()) {
                throw_if($server->isSuspended(), Refused::class, 'suspended');
                throw_if($change->cancel, Refused::class, 'cancelled');
                // Rights can be taken away meanwhile. Until files are moved the change then ends; after that it is brought to an end,
                // because half a change is worse for the server than a whole one.
                throw_unless($change->touched() || $change->allowed($server), Refused::class, 'rights');
                throw_if($busy && ! $change->touched(), Refused::class, 'busy');
            }
            if ($busy) {
                $this->alive($change);

                return 15;
            }
            $wait = $this->{$change->step}($change);
            $this->remember($change, ['again' => null, 'waiting' => null]);
            $this->alive($change);

            return $wait;
        } catch (Refused $problem) {
            $this->alive($change);

            return $this->turnBack($change, $problem->getMessage());
        } catch (Throwable $problem) {
            return $this->tryAgain($change, $problem);
        } finally {
            Auth::forgetGuards();
        }
    }

    /** The node may be away for a moment, or for an hour. */
    private function alive(Change $change): void
    {
        // A change that is over keeps only what forget() left of it.
        if (isset($change->data['died'])) {
            $change->data = array_diff_key($change->data, ['died' => 0]);
        }
    }

    /** The same step ended its worker three times: it is not begun a fourth time. */
    private function died(Change $change): int
    {
        $this->alive($change);
        if ($change->undoing) {
            $change->forceFill(['status' => 'failed', 'finished_at' => now()]);
            $this->forget($change);

            return self::NEXT;
        }

        return $change->settled() ? $this->finish($change, 'crashed') : $this->turnBack($change, $change->step);
    }

    private function tryAgain(Change $change, Throwable $problem): int
    {
        $this->alive($change);
        $again = ($change->data['again'] ?? 0) + 1;
        $away = $problem instanceof DaemonConnectionException && $problem->getStatusCode() === 504;
        $this->remember($change, ['again' => $again, 'waiting' => $away && $again > 1 ? 'node' : null]);
        if ($change->undoing) {
            // Putting back is never given up: the files are there, only the node is not.
            if ($again === 10) {
                report($problem);
            }

            return min(300, self::WAIT * $again);
        }
        if ($again <= ($away && $change->touched() ? self::PATIENCE : 5)) {
            return min(60, self::WAIT * $again);
        }
        report($problem);
        if ($change->settled()) {
            return $this->finish($change, $change->step === 'settle' ? 'left' : 'crashed');
        }

        return $this->turnBack($change, $away ? 'node' : $change->step);
    }

    /** Before anything is stopped or moved: the game to go back to is there, and it is the one that was put away. */
    private function check(Change $change): int
    {
        $this->whole($change);

        return $this->forward($change);
    }

    private function whole(Change $change): void
    {
        $comes = Kept::query()->findOrFail($change->data['comes']);
        // A folder that is gone means that somebody deleted it. An empty one is a game too.
        throw_unless($this->files->has($comes->folder()), Refused::class, 'files_gone');
        $stock = Stock::unpack($comes->stock);
        $found = $stock === null ? null : Stock::compare($this->files, $comes->folder(), $stock, 150);
        throw_if($found !== null && $found['mark'] !== ($change->data['trust'] ?? null), Refused::class, 'changed');
    }

    private function stop(Change $change): int
    {
        $state = $this->state();
        if ($state['state'] !== 'offline') {
            // The panel's own reading, which the summary shows, may be 20 seconds old. If this fails, the server is started again.
            $this->remember($change, ['running' => true]);
        }
        if (! isset($change->data['size'])) {
            // The disk as it is now, without the games that wait: so large is the one that is left. Only used when it is too large to be added up below.
            $used = (int) ($state['utilization']['disk_bytes'] ?? 0);
            $size = $used - (int) Kept::of($this->server, 'kept', 'leaving')->sum('size');
            $known = Kept::of($this->server, 'kept', 'leaving')->whereNull('size')->doesntExist();
            $this->remember($change, ['size' => $known && $used > 0 && $size > 0 ? $size : null]);
        }
        if ($state['state'] === 'offline') {
            return $this->forward($change);
        }
        if (time() - ($change->data['stopping'] ?? time()) > self::STOP) {
            // Nobody is thrown out by force here: that can damage a world.
            throw new Refused('stop');
        }
        // While the node is busy with another start or stop it lets this one drop without a word, so it is said again until it is heard.
        if ($state['state'] !== 'stopping' && time() - ($change->data['said'] ?? 0) >= 10) {
            $this->remember($change, ['stopping' => $change->data['stopping'] ?? time(), 'said' => time()]);
            $this->power->send($this->server, 'stop');
        }

        return self::WAIT;
    }

    private function backup(Change $change): int
    {
        if (! isset($change->data['backup'])) {
            $name = mb_strimwidth("$change->from_name, before $change->to_name", 0, 190);
            // The work may have been interrupted after the backup was ordered and before that was written down. Then that one is it.
            $backup = isset($change->data['ordered'])
                ? Backup::query()->where('server_id', $this->server->id)->where('name', $name)->where('created_at', '>=', Carbon::createFromTimestamp($change->data['ordered'] - 1))->latest('id')->first()
                : null;
            if ($backup === null) {
                $this->remember($change, ['ordered' => time()]);
                $change->save();
                try {
                    $backup = $this->backups->initiate($this->server, $name);
                } catch (Throwable $problem) {
                    report($problem);
                    throw new Refused('backup');
                }
            }
            $this->remember($change, ['backup' => $backup->uuid, 'backup_name' => $backup->name, 'since' => time()]);

            return self::WAIT;
        }
        $backup = Backup::query()->where('uuid', $change->data['backup'])->first();
        if ($backup?->completed_at !== null && $backup->is_successful) {
            return $this->forward($change);
        }
        if ($backup === null || $backup->completed_at !== null || time() - $change->data['since'] > self::BACKUP) {
            throw new Refused('backup');
        }

        return self::WAIT * 2;
    }

    private function away(Change $change): int
    {
        // Somebody may have started it again, for example during a long backup.
        if ($this->state()['state'] !== 'offline') {
            throw_if(($change->data['restarted'] ?? 0) > 1, Refused::class, 'started');
            $this->remember($change, ['restarted' => ($change->data['restarted'] ?? 0) + 1, 'stopping' => null]);
            $change->step = 'stop';

            return self::NEXT;
        }
        $leaves = Kept::query()->findOrFail($change->data['leaves']);
        $folder = $leaves->folder();
        if (! $change->touched()) {
            throw_if($this->files->has($folder), RuntimeException::class, 'The folder for the old game is there already.');
            // Written down while nothing runs, so that it can be compared when the game comes back.
            $stock = Stock::take($this->files, '', 60, ServerFiles::stay());
            $leaves->forceFill(['stock' => Stock::pack($stock)])->save();
            $this->remember($change, ['away' => true] + ($stock['all'] ? ['size' => $stock['size']] : []));
            $change->moved = true;
            // Written down before the first file moves.
            $change->save();
        }
        $this->files->folder(ServerFiles::OURS);
        $this->files->folder($folder);
        $this->files->move($this->files->game(), '/', $folder);
        throw_if($this->files->game() !== [], RuntimeException::class, 'Some files could not be put away.');
        $this->remember($change, ['cleared' => true]);

        return $this->forward($change);
    }

    /** Egg, image, start command, values and ports, all at once or not at all. */
    private function change(Change $change): int
    {
        if (! isset($change->data['changed'])) {
            $to = $change->data['to'];
            DB::transaction(function () use ($change, $to): void {
                $server = Server::query()->whereKey($this->server->id)->lockForUpdate()->firstOrFail();
                $egg = Egg::query()->with('variables')->find($to['egg_id']) ?? throw new Refused('gone');
                // Ports are looked for again: since the summary somebody else may have taken one.
                $coming = Kept::query()->findOrFail($change->data['comes']);
                $plan = Ports::plan($server, $to['ports'], Kept::query()->find($change->data['leaves'])?->ports ?? [], $to['before']);
                throw_if($plan['stop'] !== null, Refused::class, $plan['stop'] ?? '');
                $had = Allocation::query()->where('server_id', $server->id)->pluck('id')->all();
                Ports::take($server, $plan['use'], $change->to_name);

                $server = $this->changeEgg->change($server, $egg);
                self::set($server, $to['startup'] ?? $server->startup, $to['image'] ?? $server->image, $to['variables']);
                foreach ($plan['use'] as $port) {
                    $variable = $port['variable'] === null ? null : $egg->variables->firstWhere('env_variable', $port['variable']);
                    if ($variable !== null) {
                        ServerVariable::query()->updateOrCreate(['server_id' => $server->id, 'variable_id' => $variable->id], ['variable_value' => (string) $port['port']]);
                    }
                }
                $coming->forceFill(['ports' => $plan['use'], 'startup' => $server->startup, 'image' => $server->image])->save();
                $this->remember($change, ['changed' => true, 'took' => array_values(array_diff(array_column($plan['use'], 'id'), $had)), 'release' => $plan['release']]);
                $change->save();
            });
        }
        Daemon::server($this->server->refresh())->sync();

        return $this->forward($change);
    }

    /** Runs the install script of the egg in the container the node makes for it. */
    private function install(Change $change): int
    {
        if (! isset($change->data['installing'])) {
            if ($this->server->status !== Server::STATUS_INSTALLING && ($wait = $this->clear($change)) !== null) {
                return $wait;
            }
            $since = time();
            if ($this->server->status === Server::STATUS_INSTALLING) {
                // It was started, and the work was interrupted before that was written down.
                $since = $this->server->updated_at->getTimestamp();
            } else {
                $this->beginInstalling();
            }
            $this->remember($change, ['installing' => $since]);
            $change->save();

            return self::WAIT;
        }
        if ($change->installing($this->server)) {
            throw_if(time() - $change->data['installing'] > 60 * (int) Rules::get('minutes'), Refused::class, 'slow');

            return self::WAIT;
        }
        throw_if($this->server->status !== null, Refused::class, 'install');
        // Wings calls every installer that ended a success, also one that broke off. Nothing there is all that can be seen from here.
        $this->remember($change, ['empty' => $this->files->game() === [] ? true : null]);

        return $this->forward($change);
    }

    /** Whoever suspends the server at this very moment is not written over: the row is held from the look until the panel's own writing is done. */
    private function beginInstalling(): void
    {
        $this->server = DB::transaction(function (): Server {
            $server = Server::query()->lockForUpdate()->findOrFail($this->server->id);
            throw_if($server->isSuspended(), Refused::class, 'suspended');

            return $this->reinstall->reinstall($server);
        });
    }

    private function bring(Change $change): int
    {
        $folder = Kept::query()->findOrFail($change->data['comes'])->folder();
        if (! isset($change->data['bringing'])) {
            if (($wait = $this->clear($change)) !== null) {
                return $wait;
            }
            // Once more: stopping and putting away took a while.
            $this->whole($change);
            $this->remember($change, ['bringing' => true]);
            $change->save();
        }
        throw_unless($this->files->bring($folder), RuntimeException::class, 'Some files could not be brought back.');

        return $this->forward($change);
    }

    /**
     * The old game is put away, so nothing may be here. The console and the node itself can start a server at any time, though, and then the old program
     * has made new files. @return int|null seconds to wait, null when it is empty
     */
    private function clear(Change $change): ?int
    {
        if ($this->state()['state'] !== 'offline') {
            $this->end($change);

            return self::WAIT * 2;
        }
        if (($made = $this->files->game()) !== []) {
            $this->files->remove(...$made);
            throw_if($this->files->game() !== [], RuntimeException::class, 'Some files could not be taken away.');
        }
        $this->remember($change, ['ending' => null]);

        return null;
    }

    /** Stops something that should not run. It has no world anybody knows, so in the end it is ended by force. */
    private function end(Change $change): void
    {
        $since = $change->data['ending'] ?? time();
        $this->remember($change, ['ending' => $since]);
        $this->power->send($this->server, time() - $since > self::STOP ? 'kill' : 'stop');
    }

    /** From here on there is no way back by itself: what was to be deleted is deleted, and ports nobody needs any more go back. */
    private function settle(Change $change): int
    {
        $leaves = Kept::query()->find($change->data['leaves']);
        $comes = Kept::query()->findOrFail($change->data['comes']);
        if (! isset($change->data['settled'])) {
            // After an installation that left nothing the old game may be all this server has, so it stays.
            $empty = $change->data['empty'] ?? false;
            // Looked at once more: an hour may have passed, and what is deleted now does not come back.
            $delete = $change->files !== 'keep' && ! $empty && $change->allowed($this->server) && ($change->user()?->can('file.delete', $this->server) ?? false);
            DB::transaction(function () use ($change, $leaves, $comes, $delete, $empty): void {
                $comes->forceFill(['state' => 'current', 'size' => null, 'kept_at' => null, 'stock' => null])->save();
                $leaves?->forceFill(['state' => $delete ? 'leaving' : 'kept', 'deleted_by' => $delete ? $change->user_id : null, 'size' => $change->data['size'] ?? null, 'kept_at' => now()])->save();
                Ports::release($this->server, $change->data['release'] ?? []);
                $this->remember($change, ['settled' => true, 'spared' => $change->files !== 'keep' && ! $delete && ! $empty ? true : null]);
                $change->save();
            });
        }
        Daemon::server($this->server->refresh())->sync();
        if ($leaves?->state === 'leaving') {
            if ($this->files->has($leaves->folder())) {
                $this->files->remove($leaves->folder());
            }
            $leaves->delete();
        }
        if ($change->kind === 'back') {
            $this->files->tidy($comes->folder());
        } else {
            $this->files->tidy(ServerFiles::OURS.'/0');
        }

        return $this->forward($change);
    }

    /** Whether it really comes up. If not, nothing is turned back: the files are fine, and the console says more than we know. */
    private function start(Change $change): int
    {
        if ($this->server->isSuspended()) {
            return $this->finish($change, 'suspended');
        }
        $state = $this->state()['state'];
        if (! isset($change->data['starting'])) {
            if ($state === 'offline') {
                $this->power->send($this->server, 'start');
            }
            $this->remember($change, ['starting' => time()]);

            return self::WAIT;
        }
        $since = time() - $change->data['starting'];
        if ($state === 'running') {
            return $this->finish($change, null);
        }
        if ($state === 'offline' && ($since > 45 || ($change->data['seen'] ?? false))) {
            // Some games want a yes to their licence first. The panel asks for it in the console.
            return $this->finish($change, in_array('eula', (array) $this->server->egg->features, true) && ! $this->files->licensed() ? 'eula' : 'crashed');
        }
        if ($state !== 'offline') {
            $this->remember($change, ['seen' => true]);
        } elseif ($since > 20 && ! isset($change->data['retried'])) {
            // The node lets a start drop while it is busy with something else.
            $this->remember($change, ['retried' => true]);
            $this->power->send($this->server, 'start');
        }

        return $since > self::START ? $this->finish($change, 'slow_start') : self::WAIT;
    }

    private function forward(Change $change): int
    {
        $place = array_search($change->step, $change->steps, true);
        $next = $change->steps[$place + 1] ?? null;
        if ($next === null) {
            return $this->finish($change, null);
        }
        $change->step = $next;

        return self::NEXT;
    }

    private function finish(Change $change, ?string $note): int
    {
        // That nothing was installed, or that files were kept after all, matters more than a slow start.
        $note = match (true) {
            $change->data['empty'] ?? false => 'empty',
            $change->data['spared'] ?? false => 'kept_rights',
            default => $note,
        };
        $change->forceFill(['status' => 'done', 'note' => $note, 'finished_at' => now()]);
        Activity::event('server:eggs.'.$change->kind)->subject($this->server)->property(['from' => $change->from_name, 'to' => $change->to_name])->log();
        $this->forget($change);

        return self::NEXT;
    }

    private function turnBack(Change $change, string $why): int
    {
        $change->undoing = true;
        $change->note = $why;
        $this->remember($change, ['again' => null, 'waiting' => null, 'ending' => null]);

        return self::NEXT;
    }

    /** Puts everything back as it was. Runs as often as it takes. */
    private function undo(Change $change): int
    {
        $server = $this->server;
        $data = $change->data;
        if ($change->touched()) {
            // While the installer of the node still works, it would write between the files that come back.
            if ($change->installing($server)) {
                $this->remember($change, ['waiting' => 'installer']);

                return 10;
            }
            if ($this->state()['state'] !== 'offline') {
                $this->end($change);

                return self::WAIT * 2;
            }
            $leaves = Kept::query()->findOrFail($data['leaves']);
            $comes = Kept::query()->findOrFail($data['comes']);
            if (($data['cleared'] ?? false) && ! isset($data['returning'])) {
                // All of the old game is in its folder, so what lies outside belongs to the new one.
                $out = $this->files->game();
                if ($data['bringing'] ?? false) {
                    // A kept game goes back into its folder. What is still there under the same name is the real one.
                    $this->files->folder($comes->folder());
                    $there = $this->files->in($comes->folder());
                    $this->files->move(array_values(array_diff($out, $there)), '/', $comes->folder());
                    $out = array_values(array_intersect($out, $there));
                }
                if ($out !== []) {
                    $this->files->remove(...$out);
                }
                throw_if($this->files->game() !== [], RuntimeException::class, 'Some files of the new game could not be taken away.');
                $this->remember($change, ['returning' => true]);
                $change->save();
            }
            throw_unless($this->files->bring($leaves->folder()), RuntimeException::class, 'Some files could not be brought back.');
            if ($data['changed'] ?? false) {
                DB::transaction(function () use ($change, $data, $server): void {
                    $was = $data['was'];
                    if ($was['egg_id'] !== $server->egg_id && ($egg = Egg::query()->find($was['egg_id'])) !== null) {
                        $server = $this->changeEgg->change($server, $egg);
                    }
                    self::set($server, $was['startup'], $was['image'], $was['variables']);
                    Ports::release($server, $data['took'] ?? []);
                    $this->remember($change, ['changed' => null, 'took' => null]);
                    $change->save();
                });
                $server->refresh();
            }
            if (in_array($server->status, [Server::STATUS_REINSTALL_FAILED, Server::STATUS_INSTALL_FAILED], true)) {
                $server->forceFill(['status' => null])->save();
            }
            Daemon::server($server)->sync();
            $this->files->tidy($leaves->folder());
        }
        if ($change->kind === 'switch') {
            Kept::query()->whereKey($data['comes'])->delete();
        } else {
            Kept::query()->whereKey($data['comes'])->where('state', 'coming')->update(['state' => 'kept']);
        }
        if (($data['running'] ?? false) && ! $server->isSuspended() && $this->state()['state'] === 'offline') {
            rescue(fn () => $this->power->send($server, 'start'));
        }
        $change->forceFill(['status' => $change->note === 'cancelled' ? 'cancelled' : 'failed', 'finished_at' => now()]);
        Activity::event('server:eggs.'.$change->status)->subject($server)->property(['from' => $change->from_name, 'to' => $change->to_name])->log();
        $this->forget($change);

        return self::NEXT;
    }

    /** Start command, image and stored values exactly like this. @param array<string, string> $variables */
    private static function set(Server $server, string $startup, string $image, array $variables): void
    {
        $server->forceFill(['startup' => $startup, 'image' => $image])->save();
        foreach ($server->egg()->firstOrFail()->variables as $variable) {
            $value = $variables[$variable->env_variable] ?? null;
            $stored = ServerVariable::query()->where('server_id', $server->id)->where('variable_id', $variable->id);
            $value === null ? $stored->delete() : ServerVariable::query()->updateOrCreate(['server_id' => $server->id, 'variable_id' => $variable->id], ['variable_value' => $value]);
        }
    }

    /** Values of variables are only needed while the change runs. */
    private function forget(Change $change): void
    {
        $change->data = array_intersect_key($change->data, array_flip(['backup_name', 'leaves', 'comes']));
    }

    /** @return array{state: string, utilization: array<string, mixed>} */
    private function state(): array
    {
        // Asked directly: the panel's own reading may be 20 seconds old.
        $state = json_decode((string) json_encode(Daemon::server($this->server)->details()), true);
        // No answer is not "off": files are only moved when the node says that nothing runs.
        throw_unless(is_string($state['state'] ?? null) && $state['state'] !== '', RuntimeException::class, 'The node did not say whether the server runs.');

        return $state + ['utilization' => []];
    }

    /** @param array<string, mixed> $facts */
    private function remember(Change $change, array $facts): void
    {
        $change->data = array_filter($facts + $change->data, fn (mixed $x): bool => $x !== null);
    }
}
