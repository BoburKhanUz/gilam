<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Push;

use RuntimeException;

/** Rate limited, provider unavailable or unreachable: worth retrying later. */
final class PushTemporarilyFailed extends RuntimeException {}
