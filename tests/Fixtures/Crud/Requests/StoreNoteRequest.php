<?php

declare(strict_types=1);

namespace ApexDocs\Tests\Fixtures\Crud\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class StoreNoteRequest extends FormRequest
{
    public function rules(): array
    {
        return ['title' => 'required|string|max:80', 'store_only' => 'integer'];
    }
}
