<?php

declare(strict_types=1);

namespace SwitchGame;

use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** The pictures the owner chose, from the panel itself. */
final class PictureController
{
    public function __invoke(Request $request, int $game): Response
    {
        $picture = Game::query()->whereKey($game)->when(! $request->user()->root_admin, fn ($query) => $query->where('shown', true))->value('picture');
        abort_if($picture === null, 404);

        return new Response((string) base64_decode((string) $picture), 200, [
            'Content-Type' => 'image/webp',
            // The address changes with the picture.
            'Cache-Control' => 'private, max-age=2592000, immutable',
            'X-Content-Type-Options' => 'nosniff',
            'Cross-Origin-Resource-Policy' => 'same-origin',
        ]);
    }
}
