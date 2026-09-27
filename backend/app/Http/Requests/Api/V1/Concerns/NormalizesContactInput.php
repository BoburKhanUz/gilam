<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Concerns;

use App\Support\PhoneNumber;
use Illuminate\Support\Arr;

/**
 * Phones to E.164 and emails to lower case before validation, so uniqueness
 * checks and stored values use one canonical form. Works for nested keys
 * (e.g. "owner.phone").
 */
trait NormalizesContactInput
{
    /** @return list<string> */
    protected function phoneFields(): array
    {
        return ['phone'];
    }

    /** @return list<string> */
    protected function emailFields(): array
    {
        return ['email'];
    }

    protected function prepareForValidation(): void
    {
        $input = $this->all();

        foreach ($this->phoneFields() as $key) {
            $value = Arr::get($input, $key);
            if (is_string($value)) {
                Arr::set($input, $key, PhoneNumber::normalize($value));
            }
        }

        foreach ($this->emailFields() as $key) {
            $value = Arr::get($input, $key);
            if (is_string($value)) {
                $value = mb_strtolower(trim($value));
                Arr::set($input, $key, $value === '' ? null : $value);
            }
        }

        $this->replace($input);
    }

    /** "prohibited" for every field a client must never set. @param list<string> $fields */
    protected static function prohibit(array $fields): array
    {
        return array_fill_keys($fields, ['prohibited']);
    }

    public function messages(): array
    {
        return [
            '*.regex' => 'The :attribute must be a valid international phone number, e.g. +998901234567.',
            '*.prohibited' => 'The :attribute field cannot be set by the client.',
        ];
    }
}
