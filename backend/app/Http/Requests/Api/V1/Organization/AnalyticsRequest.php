<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Organization;

use App\Domain\Reports\FactoryAnalytics;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * GET organization/analytics/* — ?period=&date=&from=&to= (ReportPeriodInput,
 * default today); the trend also takes ?bucket=day|week|month, allowed only
 * while the period has at most 62 such buckets (default: chosen by length).
 */
class AnalyticsRequest extends FormRequest
{
    use ReportPeriodInput;

    public function rules(): array
    {
        return [...$this->periodRules(), 'bucket' => ['sometimes', 'string', 'in:'.implode(',', FactoryAnalytics::BUCKETS)]];
    }

    public function after(): array
    {
        return [
            $this->periodLengthCheck(),
            function (Validator $validator) {
                if ($validator->errors()->isEmpty() && is_string($this->input('bucket'))
                    && count(FactoryAnalytics::buckets($this->reportPeriod(), $this->input('bucket'))) > FactoryAnalytics::MAX_BUCKETS) {
                    $validator->errors()->add('bucket', 'This bucket gives more than '.FactoryAnalytics::MAX_BUCKETS.' points for the period.');
                }
            },
        ];
    }

    public function bucket(): string
    {
        return $this->validated('bucket') ?? FactoryAnalytics::defaultBucket($this->reportPeriod());
    }
}
