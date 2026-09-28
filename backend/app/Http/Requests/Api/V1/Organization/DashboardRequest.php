<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Organization;

use Illuminate\Foundation\Http\FormRequest;

/**
 * GET organization/dashboard — ?period=&date=&from=&to= (ReportPeriodInput).
 * Plain from/to (Phase 4) still works as a custom period. Default: today.
 */
class DashboardRequest extends FormRequest
{
    use ReportPeriodInput;

    public function rules(): array
    {
        return $this->periodRules();
    }
}
