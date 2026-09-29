<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Admin;

use App\Domain\Audit\AuditAction;
use App\Domain\Platform\PlatformAuditScope;
use App\Http\Requests\Api\V1\Organization\ReportPeriodInput;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * GET admin/audit-logs — ?scope=platform|factory&action=&factory_id=&actor_id=
 * &period=&date=&from=&to= (optional) &per_page=&page=.
 */
class ListPlatformAuditLogsRequest extends FormRequest
{
    use ReportPeriodInput;

    public function rules(): array
    {
        return [
            ...$this->periodRules(),
            'scope' => ['sometimes', Rule::in([PlatformAuditScope::PLATFORM, PlatformAuditScope::FACTORY])],
            'action' => ['sometimes', Rule::enum(AuditAction::class)],
            'factory_id' => ['sometimes', 'integer', 'min:1'],
            'actor_id' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }

    public function perPage(): int
    {
        return (int) $this->validated('per_page', 20);
    }
}
