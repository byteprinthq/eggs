<?php

declare(strict_types=1);

namespace SwitchGame;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/**
 * One change of game, running or over.
 *
 * @property int $id
 * @property int $server_id
 * @property int|null $user_id
 * @property string $user_name
 * @property string $kind switch (a new game) or back (one that was kept)
 * @property string $files what happens to those of the game before: keep, backup (delete them after a backup) or empty (delete them)
 * @property string $status running, done, failed or cancelled
 * @property bool $undoing something went wrong or was cancelled, and everything is put back
 * @property string $step
 * @property list<string> $steps
 * @property int $tick
 * @property string $from_name
 * @property string $to_name
 * @property array<string, mixed> $data encrypted: values of variables are in it
 * @property string|null $note
 * @property bool $moved files were moved, so it counts for the day whatever became of it
 * @property bool $cancel a column of its own, so that a running step does not write over it
 */
final class Change extends Model
{
    protected $table = 'eggsx_changes';

    protected $guarded = [];

    protected $attributes = ['tick' => 0, 'undoing' => false, 'cancel' => false, 'moved' => false];

    protected function casts(): array
    {
        return ['steps' => 'array', 'data' => 'encrypted:array', 'undoing' => 'boolean', 'cancel' => 'boolean', 'moved' => 'boolean', 'finished_at' => 'datetime'];
    }

    public static function runningOn(Server $server): ?self
    {
        return self::query()->where('server_id', $server->id)->where('status', 'running')->first();
    }

    /** What counts for the limit of a day: everything that moved files, also when it did not work out or was cancelled. */
    public static function today(Server $server): int
    {
        return self::query()->where('server_id', $server->id)->where(fn ($query) => $query->where('moved', true)->orWhereIn('status', ['done', 'running']))->where('created_at', '>', now()->subDay())->count();
    }

    /** Until when the next change of this server waits after the last one; null: it does not. */
    public static function waits(Server $server): ?string
    {
        $minutes = (int) Rules::get('wait');
        if ($minutes < 1) {
            return null;
        }
        // Counted from the end of the last change that moved something; one that was cancelled before that costs nobody time.
        $last = self::query()->where('server_id', $server->id)->where(fn ($query) => $query->where('moved', true)->orWhere('status', 'done'))->whereNotNull('finished_at')->max('finished_at');
        $until = $last === null ? null : CarbonImmutable::parse($last, config('app.timezone'))->addMinutes($minutes);

        return $until !== null && $until->isFuture() ? $until->toIso8601ZuluString() : null;
    }

    /** When the next change is possible again for somebody whose number of a day is used up; null while one is left. */
    public static function again(Server $server, int $day): ?string
    {
        if ($day < 1) {
            return null;
        }

        return self::query()->where('server_id', $server->id)->where(fn ($query) => $query->where('moved', true)->orWhereIn('status', ['done', 'running']))->where('created_at', '>', now()->subDay())
            ->latest('created_at')->skip($day - 1)->first()?->created_at?->toImmutable()->addDay()->toIso8601ZuluString();
    }

    /** False where what is written in the row cannot be read, such as after the key of the panel has changed. The pages leave such a row out. */
    public function readable(): bool
    {
        try {
            $this->data;

            return true;
        } catch (DecryptException) {
            return false;
        }
    }

    public function server(): ?Server
    {
        return Server::query()->find($this->server_id);
    }

    public function user(): ?User
    {
        return User::query()->find($this->user_id);
    }

    /** Whether the person who asked for this may still do all of it. */
    public function allowed(Server $server): bool
    {
        $user = $this->user();

        return $user !== null && Rules::may($user, $server) && array_filter($this->data['needs'] ?? [], fn (string $right): bool => ! $user->can($right, $server)) === [];
    }

    /** Whether files have been moved, so that there is something to put back. */
    public function touched(): bool
    {
        return $this->data['away'] ?? false;
    }

    /** The old game is whole until this. After it the change is brought to its end. */
    public function settled(): bool
    {
        return $this->step === 'start' || ($this->data['settled'] ?? false);
    }

    /**
     * Whether the installer this change has started still works. The status of a server does not tell: a suspension takes its place. When an installer has
     * ended, the panel writes down the time, whatever came of it.
     */
    public function installing(Server $server): bool
    {
        $since = $this->data['installing'] ?? null;

        return $since !== null && ($server->installed_at === null || $server->installed_at->getTimestamp() < $since);
    }

    /** What the page shows. Nothing in it that only the owner of the panel should know. */
    public function shown(): array
    {
        return [
            'id' => $this->id, 'kind' => $this->kind, 'files' => $this->files, 'status' => $this->status, 'undoing' => $this->undoing,
            'step' => $this->step, 'steps' => $this->steps, 'from' => $this->from_name, 'to' => $this->to_name, 'note' => $this->note,
            'by' => $this->user_name, 'at' => $this->created_at?->toAtomString(), 'finished' => $this->finished_at?->toAtomString(),
            'backup' => $this->data['backup_name'] ?? null,
            'can_cancel' => $this->status === 'running' && ! $this->undoing && ! $this->settled(), 'cancelling' => $this->cancel,
            // The node is away or its installer still works: nothing moves, and that is said.
            'waiting' => $this->status === 'running' ? $this->data['waiting'] ?? null : null,
        ];
    }
}
