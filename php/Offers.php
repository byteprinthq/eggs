<?php

declare(strict_types=1);

namespace SwitchGame;

use Illuminate\Support\Collection;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use Pterodactyl\Services\Extensions\ExtensionRepository;

/** Which games a server may go to. The page and every request ask here. */
final readonly class Offers
{
    public function __construct(private ExtensionRepository $extensions) {}

    /** @return Collection<int, Game> */
    public function for(Server $server): Collection
    {
        $own = Rules::forServer($server);
        if ($own['closed']) {
            return new Collection;
        }
        // A list of allowed eggs means the one the owner gave the server as well as the one it has now, else a second change would be a dead end.
        $from = [$server->egg_id, ...Kept::query()->where('server_id', $server->id)->where('origin', true)->pluck('egg_id')->all()];

        // Where the owner keeps the groups apart, a server stays in the group of its game; one without a group stays among those without.
        $groups = Rules::get('within') ? Game::query()->whereIn('egg_id', $from)->pluck('kind')->map(self::group(...))->whereNotNull()->unique()->all() : null;

        return Game::query()->with('egg.variables', 'egg.tags')->where('shown', true)->where('egg_id', '!=', $server->egg_id)->get()
            ->filter(fn (Game $game): bool => ($own['games'] === [] || in_array($game->id, $own['games'], true)) && ($game->only === [] || array_intersect($game->only, $from) !== [])
                && ($groups === null || ($groups === [] ? self::group($game->kind) === null : in_array(self::group($game->kind), $groups, true))))
            ->sortBy(fn (Game $game): string => mb_strtolower($game->called()))->values()->toBase();
    }

    /** A group as typed, without the difference of capitals and spaces around. */
    private static function group(?string $kind): ?string
    {
        $kind = mb_strtolower(trim((string) $kind));

        return $kind === '' ? null : $kind;
    }

    public function find(Server $server, int $game): Game
    {
        return $this->for($server)->firstWhere('id', $game) ?? throw new Refused('gone');
    }

    /** Whether a server may go back to a kept game: the one it came with always, any other only while the owner still offers it. */
    public function allowsBack(Server $server, Kept $kept): bool
    {
        if ($kept->egg_id === null || Rules::forServer($server)['closed']) {
            return false;
        }

        return $kept->origin || $kept->egg_id === $server->egg_id || $this->for($server)->contains('egg_id', $kept->egg_id);
    }

    /**
     * Two eggs of the same game, where changing the software is the smaller step and keeps the worlds. The licence question alone says nothing: other games
     * and proxies have it too. Both have to be a Java program with the one line in the console that a Minecraft server says when it is ready.
     */
    public static function same(Egg $one, Egg $other): bool
    {
        $minecraft = fn (Egg $egg): bool => preg_match('/^\s*java\b.*-jar\b/s', (string) $egg->startup) === 1 && str_contains((string) $egg->inherit_config_startup, 'For help, type');

        return $minecraft($one) && $minecraft($other);
    }

    /** Whether there is an extension Versions this person can use on this server. */
    public function versions(User $user, Server $server): bool
    {
        return $this->extensions->enabled()->has('versions') && str_contains($server->startup, 'java') && $user->can('ext.versions.change', $server);
    }
}
