<?php

declare(strict_types=1);

namespace ApexDocs\Tests\Fixtures\Crud;

use Illuminate\Http\Resources\Json\JsonResource;

final class NoteResource extends JsonResource
{
    public function toArray($request): array
    {
        return ['title' => (string) $this->title];
    }
}
