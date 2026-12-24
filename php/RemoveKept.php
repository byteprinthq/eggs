<?php

declare(strict_types=1);

namespace SwitchGame;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/** Deletes the files of a game nobody wants to go back to. A node that is away is asked again by Work::wake(). */
final class RemoveKept implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue;

    public int $tries = 3;

    public int $timeout = 120;

    public string $queue = 'standard';

    public function __construct(private readonly int $kept) {}

    public function handle(): void
    {
        $kept = Kept::query()->where('state', 'leaving')->find($this->kept);
        $server = $kept === null ? null : Server::query()->find($kept->server_id);
        if ($kept === null || $server === null) {
            return;
        }
        // Between the wish and now the person may have lost the right, or left. Then the files stay: they can still be deleted later.
        $user = User::query()->find($kept->deleted_by);
        if ($user === null || ! $user->can('ext.eggs.delete', $server) && ! $user->can('ext.eggs.switch', $server) || ! $user->can('file.delete', $server)) {
            $kept->forceFill(['state' => 'kept', 'deleted_by' => null])->save();

            return;
        }
        // Counted before the work: a worker that dies runs no catch, and the minute would hand the job out again for ever.
        $tries = 'eggsx:remove:'.$kept->id;
        Cache::add($tries, 0, 86400);
        if (Cache::increment($tries) > 3) {
            $kept->forceFill(['state' => 'kept', 'deleted_by' => null])->save();
            Cache::forget($tries);

            return;
        }
        $files = new ServerFiles($server);
        try {
            if ($files->has($kept->folder())) {
                $files->remove($kept->folder());
            }
            $files->tidy($kept->folder());
        } catch (DaemonConnectionException) {
            Cache::forget($tries);

            return;
        } catch (Refused) {
            // A folder with more files than can be read stays; it can be asked for again.
            $kept->forceFill(['state' => 'kept', 'deleted_by' => null])->save();
            Cache::forget($tries);

            return;
        }
        Cache::forget($tries);
        $kept->delete();
    }
}
