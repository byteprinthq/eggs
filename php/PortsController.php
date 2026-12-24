<?php

declare(strict_types=1);

namespace SwitchGame;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Pterodactyl\Contracts\Allocations\UpdatesAllocationNotes;
use Pterodactyl\Models\Allocation;
use Pterodactyl\Models\Server;

/** The ports of a server. The rights are those of the panel's own network page. */
final class PortsController
{
    use Answers;

    public function list(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'ext.eggs.view', 'allocation.read');
        $user = $request->user();
        $needed = Ports::needed($server);
        $asks = (bool) Rules::get('ports');
        $range = trim((string) Rules::get('range'));

        return new JsonResponse([
            'ports' => $server->allocations()->orderBy('port')->get()->map(fn (Allocation $one): array => [
                'id' => $one->id, 'address' => $one->ip_alias ?? $one->ip, 'port' => $one->port, 'notes' => $one->notes,
                'main' => $one->id === $server->allocation_id, 'needed' => in_array($one->id, $needed, true),
            ])->all(),
            'limit' => (int) $server->allocation_limit,
            'left' => Ports::room($server),
            'free' => $asks && Ports::anyFree($server),
            'range' => $range === '' ? null : $range,
            'asks' => $asks,
            'can_ask' => $asks && $user->can('allocation.create', $server),
            'can_note' => $user->can('allocation.update', $server),
            'can_give' => $asks && $user->can('allocation.delete', $server),
        ]);
    }

    public function look(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'allocation.create');
        abort_unless(Rules::get('ports'), 403);
        $port = (int) $request->validate(['port' => ['required', 'integer', 'between:1,65535']])['port'];

        return new JsonResponse(Ports::look($server, $port));
    }

    public function ask(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'allocation.create');
        abort_unless(Rules::get('ports'), 403);
        $port = $request->validate(['port' => ['nullable', 'integer', 'between:1,65535']])['port'] ?? null;

        return $this->answer(function () use ($server, $port): array {
            throw_if(Change::runningOn($server) !== null, Refused::class, 'busy');

            return ['port' => Ports::ask($server, $port === null ? null : (int) $port)->port];
        });
    }

    public function note(Request $request, UpdatesAllocationNotes $notes, Server $server, int $port): JsonResponse
    {
        $this->may($request, $server, 'allocation.update');
        $text = $request->validate(['notes' => ['present', 'nullable', 'string', 'max:255']])['notes'];
        $one = $server->allocations()->whereKey($port)->first();
        abort_if($one === null, 404);
        $notes->update($one, trim((string) $text) === '' ? null : trim((string) $text));

        return new JsonResponse(['notes' => $one->notes]);
    }

    public function give(Request $request, Server $server, int $port): JsonResponse
    {
        $this->may($request, $server, 'allocation.delete');
        abort_unless(Rules::get('ports'), 403);
        $one = $server->allocations()->whereKey($port)->first();
        abort_if($one === null, 404);

        return $this->answer(function () use ($server, $one): array {
            throw_if($one->id === $server->allocation_id, Refused::class, 'port_main');
            throw_if(Change::runningOn($server) !== null, Refused::class, 'busy');
            throw_if(in_array($one->id, Ports::needed($server), true), Refused::class, 'port_needed');
            Ports::release($server, [$one->id]);

            return ['given' => $one->port];
        });
    }
}
