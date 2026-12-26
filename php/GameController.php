<?php

declare(strict_types=1);

namespace SwitchGame;

use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

final class GameController
{
    use Answers;

    public function __construct(private readonly Offers $offers, private readonly Plan $plan) {}

    /**
     * What the page starts with. Quick: the node is asked only while the last change still waits for a yes to a licence, so that the notice
     * about it goes by itself once the yes is given or the server runs.
     */
    public function page(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'ext.eggs.view');
        $user = $request->user();
        $games = $this->offers->for($server);
        $kept = Kept::of($server, 'kept', 'leaving')->latest('kept_at')->get();
        $day = Rules::perDay($server);
        $now = Game::query()->with('egg')->where('egg_id', $server->egg_id)->first();
        $running = self::seen(Change::runningOn($server));
        $history = Change::query()->where('server_id', $server->id)->where('status', '!=', 'running')->latest('id')->limit(30)->get()->filter->readable()->values();
        $this->answered($server, $history->first());

        return new JsonResponse([
            'barred' => Rules::barred($user, $server),
            'can_switch' => Rules::may($user, $server),
            'can_delete' => $user->can('ext.eggs.delete', $server) && $user->can('file.delete', $server),
            'can_ports' => $user->can('allocation.read', $server),
            'now' => ['name' => Plan::nameOf($server)] + ($now?->look() ?? ['drawing' => Game::drawingFor($server->egg_id), 'picture' => null]),
            'server' => ['memory' => $server->memory, 'disk' => $server->disk],
            'games' => $games->map(function (Game $game) use ($server, $kept): array {
                $ports = Ports::plan($server, $game->ports, Kept::current($server)?->ports ?? []);

                return [
                    'id' => $game->id, 'name' => $game->called(), 'text' => $game->text, 'kind' => $game->kind,
                    'memory' => $game->memory, 'disk' => $game->disk, 'ports' => count($game->ports),
                    'fits' => [
                        'memory' => $server->memory === 0 || $game->memory <= $server->memory,
                        'disk' => $server->disk === 0 || $game->disk <= $server->disk,
                        'ports' => $ports['stop'] === null,
                    ],
                    'same' => Offers::same($server->egg, $game->egg),
                    'kept' => $kept->firstWhere(fn (Kept $one): bool => $one->egg_id === $game->egg_id && $one->state === 'kept')?->id,
                ] + $game->look();
            })->all(),
            'kept' => $kept->map(fn (Kept $one): array => [
                'id' => $one->id, 'name' => $one->name, 'size' => $one->size, 'at' => $one->kept_at?->toAtomString(), 'leaving' => $one->state === 'leaving',
                'back' => $this->offers->allowsBack($server, $one),
            ] + (Game::query()->where('egg_id', $one->egg_id)->first()?->look() ?? ['drawing' => Game::drawingFor((int) $one->egg_id), 'picture' => null]))->all(),
            'keep' => Rules::keep($server),
            'per_day' => $day,
            'again' => Change::again($server, $day),
            // Null: as often as somebody likes.
            'left_today' => $day === 0 ? null : max(0, $day - Change::today($server)),
            'versions' => $this->offers->versions($user, $server),
            'running' => $running?->shown(),
            'history' => $history->map(fn (Change $one): array => $one->shown())->all(),
        ]);
    }

    /** The page shows how the last change ended for a day. What it said about the licence is taken away for good, so nobody is asked twice. */
    private function answered(Server $server, ?Change $last): void
    {
        if ($last?->note !== 'eula' || $last->finished_at === null || $last->finished_at->lt(now()->subDay())) {
            return;
        }
        // A node that does not answer changes nothing.
        $yes = rescue(fn (): bool => (new ServerFiles($server))->licensed() || (json_decode((string) json_encode(Daemon::server($server)->details()), true)['state'] ?? '') === 'running', false, false);
        if ($yes) {
            $last->forceFill(['note' => null])->save();
        }
    }

    /** The disk, which only the node knows. */
    public function room(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'ext.eggs.view');

        return $this->answer(fn (): array => array_diff_key($this->plan->room($server), ['running' => 0]));
    }

    public function plan(Request $request, Server $server): JsonResponse
    {
        $this->allowed($request, $server);
        $input = $this->target($request);

        return $this->answer(fn (): array => array_diff_key(isset($input['kept'])
            ? $this->plan->back($server, $request->user(), $this->kept($server, $input['kept']))
            : $this->plan->switch($server, $request->user(), $this->offers->find($server, $input['game'])), ['needs' => 0]));
    }

    public function start(Request $request, Server $server): JsonResponse
    {
        $this->allowed($request, $server);
        $input = $this->target($request) + $request->validate([
            'files' => ['required', Rule::in(['keep', 'backup', 'empty'])],
            'sure' => ['boolean', Rule::requiredIf($request->input('files') === 'empty')],
            'start' => ['boolean'],
            'install' => ['boolean'],
            'image' => ['nullable', 'string', 'max:191'],
            'variables' => ['nullable', 'array', 'max:200'],
            'variables.*' => ['nullable', 'string', 'max:2000'],
            'trust' => ['nullable', 'string', 'max:64'],
        ]);

        return $this->answer(function () use ($request, $server, $input): array {
            throw_unless(Allowed::open($server), Refused::class, 'closed');
            $user = $request->user();
            $kept = isset($input['kept']) ? $this->kept($server, $input['kept']) : null;
            $game = $kept === null ? $this->offers->find($server, $input['game']) : null;
            $plan = $kept === null ? $this->plan->switch($server, $user, $game) : $this->plan->back($server, $user, $kept);
            throw_if($plan['stops'] !== [], Refused::class, $plan['stops'][0] ?? '', ['count' => Rules::perDay($server), 'when' => ($plan['stops'][0] ?? '') === 'wait' ? $plan['wait'] : Change::again($server, Rules::perDay($server))]);
            abort_if($plan['rights'] !== [], 403);
            $why = $plan['files'][$input['files']];
            abort_if($why === 'right', 403);
            throw_if($why !== null, Refused::class, $why ?? '');
            throw_if($input['files'] === 'empty' && ! ($input['sure'] ?? false), Refused::class, 'sure');
            throw_if($plan['found'] !== null && $plan['found']['mark'] !== ($input['trust'] ?? null), Refused::class, 'changed');

            $needs = [...$plan['needs'], ...($input['files'] === 'keep' ? [] : ['file.delete']), ...($input['files'] === 'backup' ? ['backup.create'] : [])];
            if ($game !== null) {
                $images = (array) $game->egg->docker_images;
                $image = $input['image'] ?? array_key_first($images);
                throw_unless(isset($images[$image]), Refused::class, 'value');
                if ($image !== array_key_first($images)) {
                    $this->may($request, $server, $needs[] = 'startup.docker-image');
                }
                $to = [
                    'egg_id' => $game->egg_id, 'startup' => null, 'image' => $images[$image], 'variables' => Variables::check($game->egg, $game, (array) ($input['variables'] ?? [])),
                    'ports' => $game->ports, 'before' => [],
                ];
            } else {
                $to = array_diff_key($kept->returns($user), ['replaced' => 0]) + [
                    'egg_id' => $kept->egg_id, 'variables' => $kept->variables,
                    'ports' => array_map(fn (array $port): array => array_intersect_key($port, ['name' => 0, 'variable' => 0, 'offset' => 0]), $kept->ports), 'before' => array_column($kept->ports, 'id'),
                ];
            }
            $start = ($input['start'] ?? true) && $plan['can_start'];
            // Whether the script of the egg runs is the owner's to say for each game; only where they leave it open does the person.
            $install = $game === null ? false : match ($game->install) {
                'never' => false,
                'person' => (bool) ($input['install'] ?? true),
                default => true,
            };
            $steps = [...($kept === null ? [] : ['check']), 'stop', ...($input['files'] === 'backup' ? ['backup'] : []), 'away', 'change', ...($kept === null ? ($install ? ['install'] : []) : ['bring']), 'settle', ...($start ? ['start'] : [])];

            $change = DB::transaction(function () use ($user, $server, $kept, $game, $input, $plan, $needs, $to, $steps, $start): Change {
                // Two people pressing at the same time: the second one sees the change of the first.
                Server::query()->whereKey($server->id)->lockForUpdate()->first();
                throw_if(Change::runningOn($server) !== null || $server->fresh()?->status !== null, Refused::class, 'busy');
                $until = Change::waits($server);
                throw_if($until !== null, Refused::class, 'wait', ['when' => $until]);
                // Counted again under the lock, so that two at once cannot pass the number of a day.
                $day = Rules::perDay($server);
                throw_if($day > 0 && Change::today($server) >= $day, Refused::class, 'today', ['count' => $day, 'when' => Change::again($server, $day)]);
                if ($kept !== null) {
                    throw_if(Kept::of($server, 'kept')->whereKey($kept->id)->update(['state' => 'coming']) !== 1, Refused::class, 'gone');
                }
                $was = Kept::facts($server);
                $leaves = Kept::current($server);
                if ($leaves === null) {
                    // The first change here, or the owner has given the server another egg since: this is what it came with.
                    Kept::of($server, 'current')->delete();
                    Kept::query()->where('server_id', $server->id)->update(['origin' => false]);
                    $leaves = Kept::query()->create(['server_id' => $server->id, 'state' => 'current', 'origin' => true, 'name' => $plan['from']] + $was);
                } else {
                    // Values may have been changed on the startup page meanwhile.
                    $leaves->forceFill($was)->save();
                }
                // A new place each time, so that nothing can lie there already.
                $leaves->forceFill(['folder' => Kept::place($leaves->name), 'stock' => null])->save();
                $comes = $kept ?? Kept::query()->create(['folder' => Kept::place($game->called()), 'server_id' => $server->id, 'egg_id' => $game->egg_id, 'state' => 'coming', 'name' => $game->called(), 'startup' => '', 'image' => '', 'variables' => []]);

                return Change::query()->create([
                    'server_id' => $server->id, 'user_id' => $user->id, 'user_name' => $user->username, 'kind' => $kept === null ? 'switch' : 'back', 'files' => $input['files'],
                    'status' => 'running', 'steps' => $steps, 'step' => $steps[0], 'from_name' => $leaves->name, 'to_name' => $comes->name,
                    'data' => ['needs' => $needs, 'was' => $was, 'to' => $to, 'leaves' => $leaves->id, 'comes' => $comes->id, 'running' => $plan['running'], 'start' => $start, 'trust' => $plan['found']['mark'] ?? null],
                ]);
            });
            Work::next($change, 0);

            return ['running' => $change->shown()];
        });
    }

    public function cancel(Request $request, Server $server): JsonResponse
    {
        $this->allowed($request, $server);

        return $this->answer(fn (): array => self::stop(self::seen(Change::runningOn($server))));
    }

    /** A change to show or to stop: none where its row cannot be read. It still keeps the server busy. */
    private static function seen(?Change $change): ?Change
    {
        return $change?->readable() ? $change : null;
    }

    /** Only a wish: the step that is running now reads it before it does the next thing. */
    private static function stop(?Change $change): array
    {
        throw_if($change === null, Refused::class, 'nothing');
        throw_if($change->undoing || $change->settled(), Refused::class, 'late');
        Change::query()->whereKey($change->id)->update(['cancel' => true]);

        return ['cancelling' => true];
    }

    public function delete(Request $request, Server $server, int $kept): JsonResponse
    {
        $this->may($request, $server, 'ext.eggs.delete', 'file.delete');

        return $this->answer(function () use ($request, $server, $kept): array {
            $one = Kept::of($server, 'kept')->find($kept) ?? throw new Refused('gone');
            throw_if(Change::runningOn($server) !== null, Refused::class, 'busy');
            throw_if(Kept::of($server, 'kept')->whereKey($one->id)->update(['state' => 'leaving', 'deleted_by' => $request->user()->id]) !== 1, Refused::class, 'gone');
            Activity::event('server:eggs.delete')->subject($server)->property('name', $one->name)->log();
            RemoveKept::dispatch($one->id);

            return ['leaving' => true];
        });
    }

    /**
     * How a change is getting on. While a server installs, the panel shuts all its addresses, so this one stands outside of them and checks for itself
     * who asks. It also takes the wish to stop.
     */
    public function running(Request $request, string $id): JsonResponse
    {
        [$server, $user] = $this->reach($request, $id);

        return new JsonResponse(['running' => self::seen(Change::runningOn($server))?->shown(), 'can_switch' => Rules::may($user, $server)]);
    }

    public function cancelRunning(Request $request, string $id): JsonResponse
    {
        [$server, $user] = $this->reach($request, $id);
        abort_unless(Rules::may($user, $server), 403);

        return $this->answer(fn (): array => self::stop(self::seen(Change::runningOn($server))));
    }

    /** @return array{Server, User} */
    private function reach(Request $request, string $id): array
    {
        $user = $request->user();
        $server = Server::query()->where('uuid', $id)->first();
        abort_if($server === null || ! ($user->root_admin || $server->owner_id === $user->id || $server->subusers()->where('user_id', $user->id)->exists()), 404);
        abort_if(! $user->can('ext.eggs.view', $server) || $server->isSuspended(), 403);

        return [$server, $user];
    }

    private function allowed(Request $request, Server $server): void
    {
        // Not a matter of rights: nobody can, so that is what is said.
        if (Rules::barred($request->user(), $server) === 'closed') {
            throw new HttpResponseException($this->answer(fn () => throw new Refused('closed')));
        }
        abort_unless(Rules::may($request->user(), $server), 403);
    }

    private function kept(Server $server, int $id): Kept
    {
        $kept = Kept::of($server, 'kept')->find($id) ?? throw new Refused('gone');
        throw_unless($this->offers->allowsBack($server, $kept), Refused::class, 'gone');

        return $kept;
    }

    /** @return array{game?: int, kept?: int} exactly one of the two */
    private function target(Request $request): array
    {
        $found = $request->validate(['game' => ['integer', 'required_without:kept', 'prohibits:kept'], 'kept' => ['integer', 'required_without:game']]);

        return array_map(intval(...), $found);
    }
}
