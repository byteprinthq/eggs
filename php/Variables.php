<?php

declare(strict_types=1);

namespace SwitchGame;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\EggVariable;

/** The values a game starts with: which a person is asked for, and whether what they say is allowed. */
final class Variables
{
    /** @return list<array<string, mixed>> what the form shows; nothing the person may not see or change */
    public static function form(Egg $egg, Game $game): array
    {
        return self::open($egg, $game)->map(fn (EggVariable $one): array => [
            'key' => $one->env_variable,
            'name' => $one->name,
            'about' => (string) $one->description,
            // Something secret is not sent out, only that there is a value.
            'value' => self::secret($one) ? '' : (string) $one->default_value,
            'secret' => self::secret($one),
            'set' => (string) $one->default_value !== '',
            // Without a good value it does not start, so it is asked for even if the owner did not say so.
            'asked' => in_array($one->env_variable, $game->asked, true) || ! self::fits($one, (string) $one->default_value),
            'required' => self::has($one, 'required'),
        ] + self::kind($one))->values()->all();
    }

    /** @return Collection<int, EggVariable> */
    private static function open(Egg $egg, Game $game): Collection
    {
        return $egg->variables->sortBy('sort_order')->filter(fn (EggVariable $one): bool => $one->user_viewable && $one->user_editable
            && ! in_array($one->env_variable, $game->hidden, true) && ! in_array($one->env_variable, array_column($game->ports, 'variable'), true))->toBase();
    }

    /**
     * Checks what somebody sent.
     *
     * @param  array<string, string|null>  $given
     * @return array<string, string> only what differs from the egg
     */
    public static function check(Egg $egg, Game $game, array $given): array
    {
        $open = self::open($egg, $game)->keyBy('env_variable');
        // A value for something the form does not offer is never taken over, and not passed over in silence.
        throw_if(array_diff(array_map(strval(...), array_keys($given)), $open->keys()->all()) !== [], Refused::class, 'value');
        $rules = $names = [];
        foreach ($open as $key => $one) {
            $rules["variables.$key"] = $one->rules;
            $names["variables.$key"] = $one->name;
        }
        $all = $open->map(fn (EggVariable $one, string $key): string => (string) ($given[$key] ?? $one->default_value))->all();
        Validator::make(['variables' => $all], $rules, [], $names)->validate();

        return array_filter($all, fn (string $value, string $key): bool => $value !== (string) $open[$key]->default_value, ARRAY_FILTER_USE_BOTH);
    }

    /** @return list<string> values the game cannot do without and nobody is asked for: the owner has to fill them in at the egg */
    public static function missing(Egg $egg, Game $game): array
    {
        $open = self::open($egg, $game)->pluck('env_variable')->all();

        return $egg->variables->filter(fn (EggVariable $one): bool => ! in_array($one->env_variable, $open, true)
            && ! in_array($one->env_variable, array_column($game->ports, 'variable'), true) && ! self::fits($one, (string) $one->default_value))->pluck('env_variable')->values()->all();
    }

    private static function fits(EggVariable $one, string $value): bool
    {
        return rescue(fn (): bool => Validator::make(['value' => $value], ['value' => $one->rules])->passes(), true, false);
    }

    private static function secret(EggVariable $one): bool
    {
        $name = $one->env_variable.' '.$one->name;
        // RCON_PORT and the like are no secret.
        $plain = preg_match('/(port|ip|host|address|enabled?)$/i', $one->env_variable) === 1;

        return preg_match('/pass(word|wd)|passphrase|token|gslt|secret|api_?key|credential/i', $name) === 1
            || (! $plain && preg_match('/(?<![a-z])(pass|pw|pwd|key|rcon|auth)(?![a-z])|(admin|server|rcon|join|user)(pw|pass|key)(?![a-z])/i', $name) === 1);
    }

    private static function has(EggVariable $one, string $rule): bool
    {
        return in_array($rule, explode('|', (string) $one->rules), true);
    }

    /** @return array{kind: 'switch'|'choice'|'number'|'text', options: list<string>, min: int|null, max: int|null} */
    private static function kind(EggVariable $one): array
    {
        $options = [];
        $range = ['min' => null, 'max' => null];
        foreach (explode('|', (string) $one->rules) as $rule) {
            [$name, $say] = [...explode(':', $rule, 2), ''];
            if ($name === 'in') {
                $options = array_map(fn (string $value): string => trim($value, '"'), explode(',', $say));
            } elseif ($name === 'between') {
                [$range['min'], $range['max']] = [...array_map(intval(...), explode(',', $say)), null];
            } elseif ($name === 'min' || $name === 'max') {
                $range[$name] = (int) $say;
            }
        }
        $kind = match (true) {
            self::has($one, 'boolean') || $options === ['0', '1'] || $options === ['1', '0'] => 'switch',
            $options !== [] => 'choice',
            self::has($one, 'integer') || self::has($one, 'numeric') || self::has($one, 'int') => 'number',
            default => 'text',
        };

        return ['kind' => $kind, 'options' => $kind === 'choice' ? $options : []] + $range;
    }
}
