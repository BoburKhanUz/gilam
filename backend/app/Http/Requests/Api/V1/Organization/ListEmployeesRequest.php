<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Organization;

/** ?status=active|inactive|suspended (suspended = login blocked). */
class ListEmployeesRequest extends ListRequest
{
    protected array $statuses = ['active', 'inactive', 'suspended'];
}
