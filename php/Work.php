<?php

declare(strict_types=1);

namespace SwitchGame;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;

/** One short step of a change; the next one follows by itself. */
final class Work implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue;

    /** Steps catch their own problems. A step that runs twice sees by its number that it is not its turn any more. */
    public int $tries = 5;

    /** Deleting many files takes the node a while. When the queue hands the same step out again after 90 seconds, the lock below stops it. */
    public int $timeout = 240;

    public string $queue = 'standard';

    public mixed $delay = null;

    public function __construct(private readonly int $change, private readonly int $tick) {}

    public function handle(Steps $steps): void
    {
        gc_collect_cycles(); // What the jobs before left lying. PHP itself waits with that until the worker is nearly full.
        $lock = Cache::lock('eggsx:work:'.$this->change, 260);
        if (! $lock->get()) {
            return;
        }
        try {
            $change = Change::query()->find($this->change);
            if ($change === null || $change->status !== 'running' || $change->tick !== $this->tick) {
                return;
            }
            $wait = $steps->run($change);
            $change->tick++;
            $change->save();
        } finally {
            $lock->release();
        }
        if ($change->status === 'running') {
            self::next($change, $wait);
        }
    }

    public static function next(Change $change, int $seconds): void
    {
        $job = new self($change->id, $change->tick);
        $job->delay = $seconds > 0 ? $seconds : null;
        dispatch($job);
    }

    /** Every minute: a change whose step got lost goes on, and what was to be deleted while a node was away is deleted. */
    /** Asked before anything runs: did a change or a removal lose its worker? */
    public static function lost(): bool
    {
        return (bool) rescue(fn (): bool => Change::query()->where('status', 'running')->where('updated_at', '<', now()->subMinutes(2))->exists()
            || Kept::query()->where('state', 'leaving')->where('updated_at', '<', now()->subMinutes(5))->exists(), false, false);
    }

    public static function wake(): void
    {
        // While something is put back, the pauses for a node that is away are up to five minutes long; on the way there they are one minute at most.
        $lost = Change::query()->where('status', 'running')->where(fn ($query) => $query
            ->where(fn ($query) => $query->where('undoing', false)->where('updated_at', '<', now()->subMinutes(2)))
            ->orWhere('updated_at', '<', now()->subMinutes(6)));
        foreach ($lost->get() as $change) {
            $change->tick++;
            $change->updated_at = now();
            $change->save();
            self::next($change, 0);
        }
        foreach (Kept::query()->where('state', 'leaving')->where('updated_at', '<', now()->subMinutes(5))->get() as $kept) {
            if (! Change::query()->where('server_id', $kept->server_id)->where('status', 'running')->exists()) {
                $kept->touch();
                RemoveKept::dispatch($kept->id);
            }
        }
    }
}
