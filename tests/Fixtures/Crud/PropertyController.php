<?php

declare(strict_types=1);

namespace ApexDocs\Tests\Fixtures\Crud;

use ApexDocs\Tests\Fixtures\Crud\Requests\StoreNoteRequest;
use ApexDocs\Tests\Fixtures\Crud\Requests\UpdateNoteRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Class strings held in property defaults and promoted parameters, and calls to a parent. */
class PropertyController extends CrudController
{
    protected string $form = StoreNoteRequest::class;

    public function __construct(protected string $shape = TagResource::class)
    {
        throw new \LogicException('Documentation must not construct a controller.');
    }

    public function fromDefault(): JsonResource
    {
        $this->validatedData($this->form);

        return new $this->shape(1);
    }

    public function ambiguous(bool $new): void
    {
        resolve($new ? StoreNoteRequest::class : UpdateNoteRequest::class);
    }

    public function partialChoices(Request $request, string $extra): void
    {
        $request->validate(['kind' => ['required', Rule::in(['a', $extra])]]);
    }

    public function viaMethod(): JsonResponse|JsonResource
    {
        return $this->respond();
    }

    public function ownShape(): NoteList
    {
        return new NoteList([]);
    }

    public function nullable(): ?NoteResource
    {
        return null;
    }

    public function reshaped(): JsonResponse
    {
        return response()->json((new NoteResource(1))->resolve());
    }

    private function respond(): JsonResource
    {
        return DB::connection() ? NoteResource::make(1) : new TagResource(1);
    }
}
