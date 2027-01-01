<?php

declare(strict_types=1);

namespace ApexDocs\Tests\Fixtures\Crud;

use Illuminate\Foundation\Http\FormRequest;

/** The shared half of a CRUD base controller: requests arrive as class strings. */
trait CrudOperations
{
    protected string $storeRequest;

    protected string $updateRequest;

    protected function performStore(): array
    {
        return $this->validatedData($this->storeRequest);
    }

    protected function performUpdate(int $id): array
    {
        return $this->validatedData($this->updateRequest);
    }

    protected function validatedData(string $requestClass): array
    {
        $resolved = resolve($requestClass);

        return $resolved instanceof FormRequest ? $resolved->validated() : [];
    }

    protected function checked(string $class): string
    {
        return $class;
    }
}
