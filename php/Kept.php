<?php

declare(strict_types=1);

namespace SwitchGame;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\ServerVariable;
use Pterodactyl\Models\User;

/**
 * A game that is on a server, or was and waits in its folder to be played again.
 *
 * @property int $id
 * @property int $server_id
 * @property int|null $egg_id
 * @property string $name
 * @property string $state current, kept, coming (a change is bringing it) or leaving (being deleted)
 * @property bool $origin what the owner gave the server in the first place
 * @property string $startup
 * @property string $image
 * @property array<string, string> $variables what was stored, encrypted here because passwords are among it
 * @property list<array{id: int, port: int, name: string, variable: string|null, offset: int|null, taken: bool}> $ports
 * @property int|null $size bytes
 * @property string $folder where it waits on the server
 * @property string|null $stock what was in it then, see Stock
 * @property int|null $deleted_by who wants it deleted
 */
final class Kept extends Model
{
    protected $table = 'eggsx_kept';

    protected $guarded = [];

    protected $attributes = ['ports' => '[]', 'origin' => false];

    protected function casts(): array
    {
        return ['origin' => 'boolean', 'variables' => 'encrypted:array', 'ports' => 'array', 'size' => 'integer', 'kept_at' => 'datetime'];
    }

    /** @return Builder<self> */
    public static function of(Server $server, string ...$states): Builder
    {
        return self::query()->where('server_id', $server->id)->whereIn('state', $states);
    }

    /** The game a server has now. When the owner gave it another egg since, that one is the game now. */
    public static function current(Server $server): ?self
    {
        $current = self::of($server, 'current')->latest('id')->first();

        return $current?->egg_id === $server->egg_id ? $current : null;
    }

    /** A name nobody has used and nobody can know beforehand: what lies in a folder from another time must not become part of this game. */
    public static function place(string $name): string
    {
        return ServerFiles::OURS.'/'.(Str::limit(Str::slug($name), 30, '') ?: 'game').'-'.Str::lower(Str::random(12));
    }

    public function folder(): string
    {
        return $this->folder;
    }

    /**
     * With which image and start line it comes back. The ones it had, if the owner gave them or still offers them; else those of the egg as it is now.
     *
     * @return array{image: string, startup: string, replaced: list<'image'|'startup'>}
     */
    public function returns(User $user): array
    {
        $egg = $this->egg();
        $images = array_values((array) $egg?->docker_images);
        $free = $this->origin || $user->root_admin || $egg === null;
        $image = $free || $images === [] || in_array($this->image, $images, true) ? $this->image : (string) $images[0];
        $startup = $free ? $this->startup : (string) $egg->startup;

        return ['image' => $image, 'startup' => $startup, 'replaced' => array_values(array_filter([$image === $this->image ? null : 'image', $startup === $this->startup ? null : 'startup']))];
    }

    public function egg(): ?Egg
    {
        return $this->egg_id === null ? null : Egg::query()->with('variables')->find($this->egg_id);
    }

    /** @return array{egg_id: int, startup: string, image: string, variables: array<string, string>} everything about a server that a change of game touches */
    public static function facts(Server $server): array
    {
        return [
            'egg_id' => $server->egg_id, 'startup' => $server->startup, 'image' => $server->image,
            'variables' => ServerVariable::query()->where('server_id', $server->id)->with('variable')->get()
                ->filter(fn (ServerVariable $one): bool => $one->variable !== null)
                ->mapWithKeys(fn (ServerVariable $one): array => [$one->variable->env_variable => (string) $one->variable_value])->all(),
        ];
    }
}
