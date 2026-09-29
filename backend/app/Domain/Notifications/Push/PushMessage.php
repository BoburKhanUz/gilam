<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Push;

/** One push: the rendered text and the string-only data the app routes with. */
final readonly class PushMessage
{
    /** @param array<string, string> $data */
    public function __construct(
        public string $title,
        public string $body,
        public array $data,
    ) {}
}
