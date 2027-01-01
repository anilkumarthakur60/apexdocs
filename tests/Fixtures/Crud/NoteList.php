<?php

declare(strict_types=1);

namespace ApexDocs\Tests\Fixtures\Crud;

use Illuminate\Http\Resources\Json\ResourceCollection;

final class NoteList extends ResourceCollection
{
    public $collects = NoteResource::class;

    public function toArray($request): array
    {
        return ['data' => $this->collection, 'total' => 1];
    }
}
