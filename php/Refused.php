<?php

declare(strict_types=1);

namespace SwitchGame;

use RuntimeException;

/** Something cannot be done, for a reason the person can understand. The message is the word the languages have a sentence for. */
final class Refused extends RuntimeException
{
    /** @param array<string, mixed> $about what the sentence names */
    public function __construct(string $why, public readonly array $about = [])
    {
        parent::__construct($why);
    }
}
