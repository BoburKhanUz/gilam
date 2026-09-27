<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Admin;

use App\Http\Requests\Api\V1\Concerns\FactoryFieldRules;
use App\Http\Requests\Api\V1\Concerns\NormalizesContactInput;
use App\Http\Requests\Api\V1\Concerns\StaffFieldRules;
use Illuminate\Foundation\Http\FormRequest;

/**
 * POST admin/factories — a factory and its owner account in one step
 * (the only way a FACTORY_OWNER comes into existence).
 */
class StoreFactoryRequest extends FormRequest
{
    use NormalizesContactInput;

    protected function phoneFields(): array
    {
        return ['phone', 'secondary_phone', 'owner.phone'];
    }

    protected function emailFields(): array
    {
        return ['email', 'owner.email'];
    }

    public function rules(): array
    {
        return [
            ...FactoryFieldRules::profile(creating: true),
            ...FactoryFieldRules::settings(),
            ...self::prohibit(FactoryFieldRules::PROHIBITED),
            'owner' => ['required', 'array'],
            ...StaffFieldRules::identity(creating: true, prefix: 'owner.'),
            ...StaffFieldRules::password('owner.password'),
            ...self::prohibit(array_map(fn (string $f) => 'owner.'.$f, StaffFieldRules::PROHIBITED)),
        ];
    }

    /** @return array<string, mixed> */
    public function factoryData(): array
    {
        return $this->safe()->except(['owner']);
    }

    /** @return array<string, mixed> */
    public function ownerData(): array
    {
        return array_intersect_key($this->validated('owner'), array_flip(['first_name', 'last_name', 'phone', 'email', 'password']));
    }
}
