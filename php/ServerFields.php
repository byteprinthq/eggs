<?php

declare(strict_types=1);

namespace SwitchGame;

use Pterodactyl\Extensions\Fields;

/** What the owner says about one server, on the page of that server. */
final class ServerFields extends Fields
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'closed' => ['nullable', 'boolean'],
            // Empty: every game that is offered.
            'games' => ['nullable', 'array', 'list', 'max:500'],
            'games.*' => ['integer', 'min:1'],
        ];
    }
}
