<?php

declare(strict_types=1);

namespace ApexDocs\Tests\Fixtures\Crud;

use ApexDocs\Tests\Fixtures\Crud\Columns\UpdatesColumns;
use ApexDocs\Tests\Fixtures\Crud\Requests\StoreNoteRequest;
use ApexDocs\Tests\Fixtures\Crud\Requests\UpdateNoteRequest;

final class NoteController extends CrudController
{
    use UpdatesColumns;

    public function __construct()
    {
        parent::__construct(
            updateRequest: UpdateNoteRequest::class,
            storeRequest: StoreNoteRequest::class,
            resource: NoteResource::class,
        );
    }
}
