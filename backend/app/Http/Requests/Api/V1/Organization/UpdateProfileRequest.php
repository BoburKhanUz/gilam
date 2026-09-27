<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Organization;

use App\Http\Requests\Api\V1\Concerns\FactoryFieldRules;
use App\Http\Requests\Api\V1\Concerns\NormalizesContactInput;
use Illuminate\Foundation\Http\FormRequest;

/** PATCH organization/profile — partial update of the public-facing profile. */
class UpdateProfileRequest extends FormRequest
{
    use NormalizesContactInput;

    protected function phoneFields(): array
    {
        return ['phone', 'secondary_phone'];
    }

    public function rules(): array
    {
        return [
            ...FactoryFieldRules::profile(creating: false),
            ...self::prohibit(FactoryFieldRules::PROHIBITED),
        ];
    }
}
