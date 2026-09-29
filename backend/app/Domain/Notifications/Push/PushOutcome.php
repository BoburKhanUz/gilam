<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Push;

enum PushOutcome: string
{
    case SENT = 'sent';
    /** The provider says the token is no longer valid (app uninstalled, token rotated). */
    case TOKEN_INVALID = 'token_invalid';
}
