<?php

declare(strict_types=1);

namespace SwitchGame;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Pterodactyl\Models\Egg;

/**
 * A game the owner offers: an egg with a name, a sentence and a picture for people.
 *
 * @property int $id
 * @property int $egg_id
 * @property Egg $egg
 * @property bool $shown
 * @property string|null $name
 * @property string|null $text
 * @property string|null $kind the group it stands in
 * @property string|null $drawing one of ours, when there is no picture
 * @property string|null $picture base64
 * @property string|null $picture_mark changes with the picture
 * @property int $memory MB, 0: does not matter
 * @property int $disk MB, 0: does not matter
 * @property list<array{name: string, variable: string|null, offset: int|null}> $ports besides the main port
 * @property list<string> $asked variables that stand in the form
 * @property list<string> $hidden variables nobody is told about
 * @property list<int> $only eggs a server has to come from; empty: any
 * @property string $install whether the install script runs on a change to it: always, never or person (who changes it decides)
 */
final class Game extends Model
{
    public const array DRAWINGS = ['hills', 'harbour', 'forest', 'towers', 'station', 'stadium', 'cave', 'workshop', 'cards', 'voice'];

    protected $table = 'eggsx_games';

    protected $guarded = [];

    protected $attributes = ['shown' => false, 'memory' => 0, 'disk' => 0, 'ports' => '[]', 'asked' => '[]', 'hidden' => '[]', 'only' => '[]', 'install' => 'always'];

    protected function casts(): array
    {
        return ['shown' => 'boolean', 'memory' => 'integer', 'disk' => 'integer', 'ports' => 'array', 'asked' => 'array', 'hidden' => 'array', 'only' => 'array'];
    }

    /** @return BelongsTo<Egg, $this> */
    public function egg(): BelongsTo
    {
        return $this->belongsTo(Egg::class);
    }

    public function called(): string
    {
        return $this->name ?? $this->egg->name;
    }

    /** @return array{drawing: string, picture: string|null} */
    public function look(bool $all = false): array
    {
        return [
            'drawing' => $this->drawing ?? self::drawingFor($this->egg_id),
            // Of a game that is not on offer nobody but the owner sees the picture.
            'picture' => $this->picture_mark === null || ! ($this->shown || $all) ? null : "/api/client/extensions/eggs/pictures/$this->id?v=$this->picture_mark",
        ];
    }

    public static function drawingFor(int $egg): string
    {
        return self::DRAWINGS[$egg % 8];
    }
}
