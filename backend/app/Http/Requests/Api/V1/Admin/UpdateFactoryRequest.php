<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Admin;

use App\Http\Requests\Api\V1\Concerns\FactoryFieldRules;
use App\Http\Requests\Api\V1\Concerns\NormalizesContactInput;
use Illuminate\Foundation\Http\FormRequest;

/** PATCH admin/factories/{factory} — profile and settings; status has its own endpoints. */
class UpdateFactoryRequest extends FormRequest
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
            ...FactoryFieldRules::settings(),
            ...self::prohibit([...FactoryFieldRules::PROHIBITED, 'owner']),
        ];
    }
}
