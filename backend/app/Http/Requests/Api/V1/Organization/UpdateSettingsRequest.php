<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Organization;

use App\Http\Requests\Api\V1\Concerns\FactoryFieldRules;
use App\Http\Requests\Api\V1\Concerns\NormalizesContactInput;
use Illuminate\Foundation\Http\FormRequest;

/** PATCH organization/settings — order acceptance, pickup/delivery, minimum order. */
class UpdateSettingsRequest extends FormRequest
{
    use NormalizesContactInput;

    public function rules(): array
    {
        return [
            ...FactoryFieldRules::settings(),
            ...self::prohibit(FactoryFieldRules::PROHIBITED),
        ];
    }
}
