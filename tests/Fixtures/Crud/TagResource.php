<?php

declare(strict_types=1);

namespace ApexDocs\Tests\Fixtures\Crud;

use Illuminate\Http\Resources\Json\JsonResource;

final class TagResource extends JsonResource
{
    public function toArray($request): array
    {
        return ['label' => (string) $this->label];
    }
}
