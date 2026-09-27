<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Organization;

use Illuminate\Foundation\Http\FormRequest;

/** Shared list query: ?search=&status=&per_page=&page= (status values per endpoint). */
class ListRequest extends FormRequest
{
    /** @var list<string> */
    protected array $statuses = [];

    public function rules(): array
    {
        return [
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'status' => ['sometimes', 'string', 'in:'.implode(',', $this->statuses)],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }

    public function perPage(): int
    {
        return (int) $this->validated('per_page', 20);
    }

    public function search(): ?string
    {
        $search = trim((string) $this->validated('search'));

        return $search === '' ? null : $search;
    }

    /** A search term safe to embed in LIKE/ILIKE. */
    public function likePattern(): ?string
    {
        $search = $this->search();

        return $search === null ? null : '%'.addcslashes($search, '%_\\').'%';
    }
}
