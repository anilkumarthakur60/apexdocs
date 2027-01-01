<?php

declare(strict_types=1);

namespace ApexDocs\Tests\Fixtures\Crud\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class UpdateNoteRequest extends FormRequest
{
    public function rules(): array
    {
        return ['title' => 'sometimes|string', 'update_only' => 'integer'];
    }
}
