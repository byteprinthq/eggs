<?php

declare(strict_types=1);

namespace SwitchGame;

use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use Pterodactyl\Services\Extensions\ExtensionSettingDefinition as Setting;
use Pterodactyl\Services\Extensions\ExtensionSettings;

/** What the owner has settled. Read fresh every time: the queue worker lives longer than a setting. */
final class Rules
{
    private const array DEFAULTS = ['per_day' => 5, 'keep' => 3, 'subusers' => true, 'ports' => true, 'range' => '', 'over' => false, 'minutes' => 60, 'wait' => 0, 'within' => false];

    /** @return list<Setting> */
    public static function form(): array
    {
        $say = fn (string $key): string => (string) trans("ext-eggs::settings.$key");

        return [
            Setting::make('per_day', 'per_day', self::DEFAULTS['per_day'], ['integer', 'between:0,100'])->field('number')->label($say('per_day'))->help($say('per_day_help')),
            Setting::make('wait', 'wait', self::DEFAULTS['wait'], ['integer', 'between:0,10080'])->field('number')->label($say('wait'))->help($say('wait_help')),
            Setting::make('within', 'within', self::DEFAULTS['within'], ['boolean'])->field('toggle')->label($say('within'))->help($say('within_help')),
            Setting::make('keep', 'keep', self::DEFAULTS['keep'], ['integer', 'between:0,50'])->field('number')->label($say('keep'))->help($say('keep_help')),
            Setting::make('subusers', 'subusers', self::DEFAULTS['subusers'], ['boolean'])->field('toggle')->label($say('subusers'))->help($say('subusers_help')),
            Setting::make('minutes', 'minutes', self::DEFAULTS['minutes'], ['integer', 'between:5,720'])->field('number')->label($say('minutes'))->help($say('minutes_help')),
            Setting::make('ports', 'ports', self::DEFAULTS['ports'], ['boolean'])->field('toggle')->label($say('ports'))->help($say('ports_help')),
            Setting::make('range', 'range', self::DEFAULTS['range'], ['nullable', 'string', 'max:200', 'regex:/^\s*\d{1,5}(\s*-\s*\d{1,5})?(\s*,\s*\d{1,5}(\s*-\s*\d{1,5})?)*\s*$/'])->label($say('range'))->help($say('range_help')),
            Setting::make('over', 'over', self::DEFAULTS['over'], ['boolean'])->field('toggle')->label($say('over'))->help($say('over_help')),
        ];
    }

    public static function get(string $key): mixed
    {
        return (new ExtensionSettings('eggs'))->get($key, self::DEFAULTS[$key]) ?? self::DEFAULTS[$key];
    }

    /** What the owner says about one server. @return array{closed: bool, games: list<int>} */
    public static function forServer(Server $server): array
    {
        $own = (new ExtensionSettings('eggs'))->fields($server);

        return ['closed' => (bool) $own->get('closed', false), 'games' => array_map(intval(...), (array) $own->get('games', []))];
    }

    /** Changes a day this server may have: the setting, or the number of its plan when that is lower. 0: as often as people like. */
    public static function perDay(Server $server): int
    {
        $set = (int) self::get('per_day');
        $planned = (int) Allowed::limit($server, 'per_day', 0);

        return $set === 0 || ($planned > 0 && $planned < $set) ? $planned : $set;
    }

    /** Games this server may keep: the setting, or the number of its plan when that is lower. */
    public static function keep(Server $server): int
    {
        return min((int) self::get('keep'), (int) Allowed::limit($server, 'keep', 50));
    }

    /** Whether somebody may change the game at all. */
    public static function may(User $user, Server $server): bool
    {
        return self::barred($user, $server) === null && $user->can('ext.eggs.switch', $server);
    }

    /** Why nobody, or not this person, can change the game of a server. @return 'closed'|'subusers'|null */
    public static function barred(User $user, Server $server): ?string
    {
        return match (true) {
            self::forServer($server)['closed'] => 'closed',
            ! self::get('subusers') && ! $user->root_admin && $user->id !== $server->owner_id => 'subusers',
            default => null,
        };
    }

    /** Whether a port is among those people may have. */
    public static function inRange(int $port, ?string $ranges = null): bool
    {
        $ranges = trim($ranges ?? (string) self::get('range'));
        if ($ranges === '') {
            return true;
        }
        foreach (explode(',', $ranges) as $range) {
            [$low, $high] = [...array_map(intval(...), explode('-', $range)), null];
            if ($port >= $low && $port <= ($high ?? $low)) {
                return true;
            }
        }

        return false;
    }
}
