<?php

declare(strict_types=1);

namespace SwitchGame;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Pterodactyl\Models\Server;

/** What the controllers have in common. */
trait Answers
{
    private function may(Request $request, Server $server, string ...$rights): void
    {
        foreach ($rights as $right) {
            abort_unless($request->user()->can($right, $server), 403);
        }
    }

    /** @param Closure(): array<string, mixed> $do */
    private function answer(Closure $do): JsonResponse
    {
        try {
            return new JsonResponse($do());
        } catch (Refused $problem) {
            $why = $problem->getMessage();

            return new JsonResponse(['stop' => $why, 'about' => $problem->about], match ($why) {
                'gone' => 404, 'node' => 503, 'value', 'picture_size', 'picture_bad', 'picture_type' => 422, default => 409
            });
        }
    }
}
