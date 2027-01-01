<?php

declare(strict_types=1);

namespace ApexDocs\Tests\Fixtures\Crud\Columns;

use ApexDocs\Tests\Fixtures\Crud\Requests\NoteColour as Colour;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Validation\Rule;

/** Lives in its own file with its own imports, which is where names must resolve. */
trait UpdatesColumns
{
    public function columns(int $id): JsonResponse|JsonResource
    {
        try {
            $resourceClass = $this->resource;

            return new $resourceClass($id);
        } catch (\Exception $e) {
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    public function recolour(Request $request): JsonResponse
    {
        $request->validate(['colour' => ['required', Rule::enum(Colour::class)]]);

        return response()->json([]);
    }
}
