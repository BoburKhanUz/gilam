<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\Auth\SecurityEvent;
use Illuminate\Support\Facades\Log;

class LogSecurityEvent
{
    public function handle(SecurityEvent $event): void
    {
        Log::channel('security')->info($event->name(), $event->context());
    }
}
