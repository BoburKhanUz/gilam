<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Organization;

use Illuminate\Foundation\Http\FormRequest;

/** POST organization/expenses/{expense}/receipt (multipart). */
class UploadReceiptRequest extends FormRequest
{
    public function rules(): array
    {
        return ['receipt' => StoreExpenseRequest::receiptRules(required: true)];
    }
}
