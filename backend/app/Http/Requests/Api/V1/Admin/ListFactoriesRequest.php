<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Admin;

use App\Http\Requests\Api\V1\Organization\ListRequest;

/** ?search=&status=active|suspended&per_page= */
class ListFactoriesRequest extends ListRequest
{
    protected array $statuses = ['active', 'suspended'];
}
