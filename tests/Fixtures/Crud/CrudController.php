<?php

declare(strict_types=1);

namespace ApexDocs\Tests\Fixtures\Crud;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;
use Symfony\Component\HttpFoundation\Response;

abstract class CrudController
{
    use CrudOperations;

    protected readonly string $resource;

    public function __construct(string $storeRequest, string $updateRequest, string $resource)
    {
        $this->storeRequest = $this->checked($storeRequest);
        $this->updateRequest = $this->checked($updateRequest);
        $this->resource = $resource;
    }

    public function index(): AnonymousResourceCollection
    {
        return $this->resource::collection($this->paginateQuery());
    }

    public function all(): AnonymousResourceCollection
    {
        return $this->resource::collection([]);
    }

    public function show(int $id): JsonResource
    {
        return new $this->resource($id);
    }

    public function store(): JsonResponse
    {
        $model = $this->performStore();

        return (new $this->resource($model))
            ->toResponse(request())
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function update(int $id): JsonResource
    {
        return new $this->resource($this->performUpdate($id));
    }

    public function destroy(int $id): JsonResponse
    {
        return response()->json(null, 204);
    }

    protected function paginateQuery(): array
    {
        return [];
    }
}
