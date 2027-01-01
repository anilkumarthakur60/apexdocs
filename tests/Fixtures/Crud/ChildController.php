<?php

declare(strict_types=1);

namespace ApexDocs\Tests\Fixtures\Crud;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Adds a rule of its own, then defers to the inherited action. */
final class ChildController extends CrudController
{
    public function __construct()
    {
        parent::__construct(Requests\StoreNoteRequest::class, Requests\UpdateNoteRequest::class, NoteResource::class);
    }

    public function store(?Request $request = null): JsonResponse
    {
        $request->validate(['captcha' => 'required|string']);

        return parent::store();
    }
}
