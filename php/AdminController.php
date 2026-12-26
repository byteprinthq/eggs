<?php

declare(strict_types=1);

namespace SwitchGame;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\EggVariable;
use Pterodactyl\Models\Server;

/** What the owner offers, and what is going on. The panel lets only administrators in here. */
final class AdminController
{
    use Answers;

    /** A picture takes about five bytes per pixel once it is open, however small its file is. This many fit into what a panel gives a request. */
    private const int PIXELS = 12_000_000;

    /** Every game, and the eggs that are none yet. */
    public function games(): JsonResponse
    {
        $games = Game::query()->with('egg.variables')->get();

        return new JsonResponse([
            'games' => $games->sortBy(fn (Game $game): string => mb_strtolower($game->called()))->values()->map(self::shown(...))->all(),
            'eggs' => Egg::query()->orderBy('name')->get(['id', 'name'])->map(fn (Egg $egg): array => ['id' => $egg->id, 'name' => $egg->name, 'offered' => $games->contains('egg_id', $egg->id)])->all(),
        ]);
    }

    /** Takes eggs into the list. People see them once the owner says so. */
    public function add(Request $request): JsonResponse
    {
        $eggs = $request->validate(['eggs' => ['required', 'array', 'list', 'min:1', 'max:200'], 'eggs.*' => ['integer', 'distinct', Rule::exists('eggs', 'id')]])['eggs'];
        foreach ($eggs as $egg) {
            Game::query()->firstOrCreate(['egg_id' => $egg]);
        }

        return $this->games();
    }

    public function save(Request $request, int $game): JsonResponse
    {
        $game = Game::query()->with('egg.variables')->findOrFail($game);
        $names = $game->egg->variables->pluck('env_variable')->all();
        $input = $request->validate([
            'shown' => ['required', 'boolean'],
            'name' => ['nullable', 'string', 'max:60'],
            'text' => ['nullable', 'string', 'max:200'],
            'kind' => ['nullable', 'string', 'max:40'],
            'drawing' => ['nullable', Rule::in(Game::DRAWINGS)],
            'memory' => ['required', 'integer', 'between:0,10000000'],
            'disk' => ['required', 'integer', 'between:0,100000000'],
            'ports' => ['present', 'array', 'list', 'max:20'],
            'ports.*.name' => ['required', 'string', 'max:40'],
            'ports.*.variable' => ['nullable', 'distinct', Rule::in($names)],
            'ports.*.offset' => ['nullable', 'integer', 'between:-1000,1000', 'not_in:0', 'distinct'],
            'asked' => ['present', 'array', 'list'],
            'asked.*' => [Rule::in($names)],
            'hidden' => ['present', 'array', 'list'],
            'hidden.*' => [Rule::in($names)],
            'only' => ['present', 'array', 'list'],
            'only.*' => ['integer', Rule::exists('eggs', 'id')],
            // A page from before the update does not send it: then it stays as it is.
            'install' => ['sometimes', Rule::in(['always', 'never', 'person'])],
        ]);
        foreach (['name', 'text', 'kind'] as $key) {
            $input[$key] = trim((string) ($input[$key] ?? '')) ?: null;
        }
        $input['ports'] = array_map(fn (array $port): array => ['name' => trim($port['name']), 'variable' => $port['variable'] ?? null, 'offset' => isset($port['offset']) ? (int) $port['offset'] : null], $input['ports']);
        $input['asked'] = array_values(array_diff($input['asked'], $input['hidden']));
        $input['only'] = array_map(intval(...), $input['only']);
        $game->forceFill($input)->save();

        return new JsonResponse(self::shown($game));
    }

    public function remove(int $game): JsonResponse
    {
        Game::query()->findOrFail($game)->delete();

        return $this->games();
    }

    /** Drawn again in our size and format, so that nothing but the picture is kept from the file. */
    public function picture(Request $request, int $game): JsonResponse
    {
        $game = Game::query()->with('egg.variables')->findOrFail($game);
        $refused = fn (string $why): JsonResponse => $this->answer(fn () => throw new Refused($why));
        if (Validator::make($request->all(), ['picture' => ['required', 'file', 'mimes:png,jpg,jpeg,webp', 'max:5120']])->fails()) {
            return $refused('picture_type');
        }
        $file = $request->file('picture');
        $size = @getimagesize($file->getRealPath());
        if ($size === false || $size[0] < 80 || $size[1] < 45 || $size[0] * $size[1] > self::PIXELS) {
            return $refused('picture_size');
        }
        $from = function_exists('imagewebp') ? @imagecreatefromstring((string) file_get_contents($file->getRealPath())) : false;
        if ($from === false) {
            return $refused('picture_bad');
        }
        // As much of the middle as fits into 16 by 9.
        [$width, $height] = [imagesx($from), imagesy($from)];
        $wide = (int) min($width, $height * 16 / 9);
        $high = (int) min($height, $width * 9 / 16);
        $to = imagecreatetruecolor(640, 360);
        imagealphablending($to, false);
        imagesavealpha($to, true);
        imagecopyresampled($to, $from, 0, 0, intdiv($width - $wide, 2), intdiv($height - $high, 2), 640, 360, $wide, $high);
        ob_start();
        imagewebp($to, null, 82);
        $picture = (string) ob_get_clean();
        $game->forceFill(['picture' => base64_encode($picture), 'picture_mark' => substr(hash('sha256', $picture), 0, 16)])->save();

        return new JsonResponse(self::shown($game));
    }

    public function noPicture(int $game): JsonResponse
    {
        $game = Game::query()->with('egg.variables')->findOrFail($game);
        $game->forceFill(['picture' => null, 'picture_mark' => null])->save();

        return new JsonResponse(self::shown($game));
    }

    /** What is changing now, what did not work and what was done last. */
    public function changes(): JsonResponse
    {
        $all = Change::query()->orderByRaw("status = 'running' desc")->latest('id')->limit(50)->get()->filter->readable()->values();
        $servers = Server::query()->whereIn('id', $all->pluck('server_id'))->get(['id', 'name', 'installed_at'])->keyBy('id');

        return new JsonResponse(['changes' => $all->map(fn (Change $one): array => $one->shown() + [
            'server' => ['id' => $one->server_id, 'name' => $servers[$one->server_id]->name],
            'stuck' => self::stuck($one, $servers[$one->server_id]),
        ])->all()]);
    }

    /**
     * An installer that never ends keeps a server shut, and Wings has no way to end it from outside. When the owner has ended its container, this tells
     * the panel, and the change goes on putting everything back.
     */
    public function release(int $change): JsonResponse
    {
        $change = Change::query()->findOrFail($change);
        abort_unless($change->readable(), 404);
        $server = $change->server();

        return $this->answer(function () use ($change, $server): array {
            throw_if($server === null || ! self::stuck($change, $server), Refused::class, 'nothing');
            DB::table('servers')->where('id', $server->id)->update(['installed_at' => now()]);
            DB::table('servers')->where('id', $server->id)->where('status', Server::STATUS_INSTALLING)->update(['status' => Server::STATUS_REINSTALL_FAILED]);
            Activity::event('server:eggs.release')->subject($server)->property(['from' => $change->from_name, 'to' => $change->to_name])->log();

            return ['released' => true];
        });
    }

    /** Every game that waits, with its place. They belong to people and stay on the servers when this extension is removed, so the owner can see where. */
    public function kept(): JsonResponse
    {
        $all = Kept::query()->whereIn('state', ['kept', 'coming', 'leaving'])->whereExists(fn ($query) => $query->from('servers')->whereColumn('servers.id', 'eggsx_kept.server_id'))
            ->whereNotIn('id', Change::query()->where('status', 'running')->where('kind', 'switch')->get()->filter->readable()->map(fn (Change $one): int => (int) ($one->data['comes'] ?? 0)))
            ->orderBy('server_id')->latest('kept_at')->limit(500)->get(['id', 'server_id', 'name', 'folder', 'size', 'kept_at']);
        $servers = Server::query()->with('node:id,name')->whereIn('id', $all->pluck('server_id'))->get(['id', 'name', 'uuid', 'node_id'])->keyBy('id');

        return new JsonResponse(['kept' => $all->map(fn (Kept $one): array => [
            'id' => $one->id, 'name' => $one->name, 'folder' => $one->folder, 'size' => $one->size, 'at' => $one->kept_at?->toAtomString(),
            'server' => ['id' => $one->server_id, 'name' => $servers[$one->server_id]->name], 'node' => $servers[$one->server_id]->node->name,
        ])->all()]);
    }

    private static function stuck(Change $change, Server $server): bool
    {
        // An installer that is merely still at work, for example after somebody cancelled, is left alone.
        return $change->status === 'running' && $change->undoing && $change->installing($server)
            && time() - $change->data['installing'] > min(15, (int) Rules::get('minutes')) * 60;
    }

    /** @return array<string, mixed> */
    private static function shown(Game $game): array
    {
        $missing = Variables::missing($game->egg, $game);

        return [
            'id' => $game->id, 'egg' => ['id' => $game->egg_id, 'name' => $game->egg->name], 'called' => $game->called(),
            'missing' => $missing,
            'servers' => Server::query()->where('egg_id', $game->egg_id)->count(),
            'variables' => $game->egg->variables->sortBy('sort_order')->values()->map(fn (EggVariable $one): array => [
                'key' => $one->env_variable, 'name' => $one->name, 'open' => $one->user_viewable && $one->user_editable,
            ])->all(),
            'own_drawing' => $game->drawing,
        ] + $game->look(true) + $game->only(['shown', 'name', 'text', 'kind', 'memory', 'disk', 'ports', 'asked', 'hidden', 'install']) + ['only' => $game->getAttribute('only')];
    }
}
