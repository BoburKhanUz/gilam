<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Organization;

use App\Models\Factory;
use App\Tenancy\TenantContext;

/** The factory of the resolved tenant context — never one named by the client. */
trait CurrentFactory
{
    protected function currentFactory(): Factory
    {
        return Factory::query()->findOrFail(app(TenantContext::class)->factoryId());
    }
}
