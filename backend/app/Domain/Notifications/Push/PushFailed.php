<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Push;

use RuntimeException;

/** Refused for good (bad credentials, malformed request): retrying cannot help. */
final class PushFailed extends RuntimeException {}
