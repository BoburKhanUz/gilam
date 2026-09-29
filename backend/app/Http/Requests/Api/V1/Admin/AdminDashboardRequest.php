<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Admin;

use App\Domain\Reports\ReportPeriod;
use App\Enums\ReportPeriodType;
use App\Http\Requests\Api\V1\Organization\ReportPeriodInput;
use Illuminate\Foundation\Http\FormRequest;

/** GET admin/dashboard — ?period=&date=&from=&to= (ReportPeriodInput); default: this month. */
class AdminDashboardRequest extends FormRequest
{
    use ReportPeriodInput;

    public function rules(): array
    {
        return $this->periodRules();
    }

    public function dashboardPeriod(): ReportPeriod
    {
        return $this->reportPeriod(defaultToday: false) ?? ReportPeriod::containing(ReportPeriodType::MONTH, ReportPeriod::today());
    }
}
