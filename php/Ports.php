<?php

declare(strict_types=1);

namespace SwitchGame;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Allocation;
use Pterodactyl\Models\Server;

/** The ports of a server: which a game needs, which are free, and who may have how many. Only ever free ones, on the address the server has. */
final class Ports
{
    /** @return Builder<Allocation> free ports beside the main one, within what the owner allows */
    private static function free(Server $server): Builder
    {
        $query = Allocation::query()->where('node_id', $server->node_id)->where('ip', $server->allocation->ip)->whereNull('server_id');
        $ranges = trim((string) Rules::get('range'));

        return $ranges === '' ? $query : $query->where(function (Builder $query) use ($ranges): void {
            foreach (explode(',', $ranges) as $range) {
                $ends = array_map(intval(...), explode('-', $range));
                $query->orWhereBetween('port', [$ends[0], $ends[1] ?? $ends[0]]);
            }
        });
    }

    /**
     * Which port each need of a game gets, and which go back.
     *
     * @param  list<array{name: string, variable: string|null, offset: int|null}>  $needs
     * @param  list<array{id: int, taken: bool}>  $leaving  the ports of the game that is left
     * @param  list<int>  $before  what a kept game had the last time
     * @return array{use: list<array<string, mixed>>, release: list<int>, new: int, stop: 'ports_free'|'ports_limit'|'ports_next'|null}
     */
    public static function plan(Server $server, array $needs, array $leaving = [], array $before = []): array
    {
        $main = $server->allocation;
        $own = Allocation::query()->where('server_id', $server->id)->whereKeyNot($main->id)->where('ip', $main->ip)->orderBy('port')->get()->keyBy('id');
        $all = Allocation::query()->where('server_id', $server->id)->count();
        $taken = array_values(array_intersect(array_column(array_filter($leaving, fn (array $port): bool => $port['taken']), 'id'), $own->keys()->all()));
        // First what the game before got for itself, then what the server has anyway, then something free.
        $mine = $own->sortBy(fn (Allocation $one): int => in_array($one->id, $before, true) ? 0 : (in_array($one->id, $taken, true) ? 1 : 2));
        $use = [];
        $stop = null;
        $new = 0;
        // Ports that must stand at a certain place are looked for first, so that no other need takes them.
        uasort($needs, fn (array $a, array $b): int => ($a['offset'] === null) <=> ($b['offset'] === null));
        foreach ($needs as $place => $need) {
            $used = array_column($use, 'id');
            if ($need['offset'] !== null) {
                $port = $main->port + $need['offset'];
                $found = $own->first(fn (Allocation $one): bool => $one->port === $port && ! in_array($one->id, $used, true))
                    // The owner fixed the place, so it does not have to lie in the range people may choose from.
                    ?? Allocation::query()->where('node_id', $server->node_id)->where('ip', $main->ip)->whereNull('server_id')->where('port', $port)->first();
            } else {
                $found = $mine->first(fn (Allocation $one): bool => ! in_array($one->id, $used, true))
                    ?? self::free($server)->whereKeyNot($used)->when($before !== [], fn (Builder $query) => $query->orderByRaw('id not in ('.implode(',', array_map(intval(...), $before)).')'))->orderBy('port')->first();
            }
            if ($found === null) {
                $stop ??= $need['offset'] === null ? 'ports_free' : 'ports_next';

                continue;
            }
            $fresh = ! $own->has($found->id);
            $new += (int) $fresh;
            $use[$place] = ['id' => $found->id, 'port' => $found->port, 'name' => $need['name'], 'variable' => $need['variable'], 'offset' => $need['offset'], 'taken' => $fresh || in_array($found->id, $taken, true)];
        }
        ksort($use);
        $release = array_values(array_diff($taken, array_column($use, 'id')));
        if ($new > 0 && $all + $new - count($release) > (int) $server->allocation_limit && ! Rules::get('over')) {
            $stop ??= 'ports_limit';
        }

        return ['use' => array_values($use), 'release' => $release, 'new' => $new, 'stop' => $stop];
    }

    /** Takes free ports for a server. Has to run in a transaction. @param list<array<string, mixed>> $use */
    public static function take(Server $server, array $use, string $game): void
    {
        foreach ($use as $port) {
            $one = Allocation::query()->whereKey($port['id'])->lockForUpdate()->first();
            if ($one?->server_id === $server->id) {
                continue;
            }
            // Between the plan and now somebody else may have got it.
            throw_if($one === null || $one->server_id !== null || $one->node_id !== $server->node_id, Refused::class, 'ports_free');
            $one->forceFill(['server_id' => $server->id, 'notes' => mb_strimwidth("$game: {$port['name']}", 0, 190)])->save();
            Activity::event('server:allocation.create')->subject($server, $one)->property('allocation', $one->toString())->log();
        }
    }

    /** Gives ports back. Never the main one, never one that is not of this server. @param list<int> $ids */
    public static function release(Server $server, array $ids): void
    {
        foreach (Allocation::query()->whereKey($ids)->where('server_id', $server->id)->whereKeyNot($server->allocation_id)->get() as $one) {
            Allocation::query()->whereKey($one->id)->where('server_id', $server->id)->update(['server_id' => null, 'notes' => null]);
            Activity::event('server:allocation.delete')->subject($server, $one)->property('allocation', $one->toString())->log();
        }
    }

    public static function room(Server $server): int
    {
        return max(0, (int) $server->allocation_limit - Allocation::query()->where('server_id', $server->id)->count());
    }

    /** One more port, a certain one if wished for. */
    public static function ask(Server $server, ?int $port): Allocation
    {
        return DB::transaction(function () use ($server, $port): Allocation {
            // Two requests at once must not both see the last place.
            Server::query()->whereKey($server->id)->lockForUpdate()->first();
            throw_if(self::room($server) < 1, Refused::class, 'ports_limit');
            $query = self::free($server)->lockForUpdate();
            $found = $port === null ? $query->orderBy('port')->first() : $query->where('port', $port)->first();
            throw_if($found === null, Refused::class, $port === null ? 'ports_free' : 'port_taken');
            $found->forceFill(['server_id' => $server->id, 'notes' => null])->save();
            Activity::event('server:allocation.create')->subject($server, $found)->property('allocation', $found->toString())->log();

            return $found;
        });
    }

    /** @return array{free: bool, near: list<int>} whether a number can be had, and which free ones lie nearest */
    public static function look(Server $server, int $port): array
    {
        $free = self::free($server)->where('port', $port)->exists();

        return ['free' => $free, 'near' => $free ? [] : self::free($server)->orderByRaw('abs(cast(port as signed) - ?)', [$port])->orderBy('port')->limit(3)->pluck('port')->sort()->values()->all()];
    }

    public static function anyFree(Server $server): bool
    {
        return self::free($server)->exists();
    }

    /** @return list<int> ports the game that is played now needs; they cannot be given back meanwhile */
    public static function needed(Server $server): array
    {
        return array_column(Kept::current($server)?->ports ?? [], 'id');
    }
}
