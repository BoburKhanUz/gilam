<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Organization;

use Illuminate\Foundation\Http\FormRequest;

/** PUT organization/expenses/{expense} — replaces the editable fields (receipt: its own endpoints). */
class UpdateExpenseRequest extends FormRequest
{
    public function rules(): array
    {
        return [...StoreExpenseRequest::fieldRules(), 'receipt' => ['prohibited']];
    }
}
