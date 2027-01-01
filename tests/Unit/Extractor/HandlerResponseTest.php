<?php

declare(strict_types=1);

use ApexDocs\Extractor\ComponentRegistry;
use ApexDocs\Extractor\ResponseExtractor;
use ApexDocs\Extractor\SchemaBuilder;
use ApexDocs\Route\Route;
use ApexDocs\Tests\Fixtures\Crud\ChildController;
use ApexDocs\Tests\Fixtures\Crud\InlineController;
use ApexDocs\Tests\Fixtures\Crud\NoteController;
use ApexDocs\Tests\Fixtures\Crud\PropertyController;
use Illuminate\Http\Resources\Json\JsonResource;

/*
 * Responses whose return type says little on its own: a union with
 * JsonResponse, or the bare JsonResource of a base controller.
 */

const NOTE_REF = ['$ref' => '#/components/schemas/NoteResource'];
const TAG_REF = ['$ref' => '#/components/schemas/TagResource'];

function handlerResponses(string $class, string $method): array
{
    return (new ResponseExtractor(new SchemaBuilder(6, new ComponentRegistry)))->extract(
        new Route(['GET'], '/x', $class.'@'.$method),
        new ReflectionClass($class),
        new ReflectionMethod($class, $method),
        'GET',
    );
}

function successSchema(string $class, string $method, string $status = '200'): ?array
{
    return handlerResponses($class, $method)[$status]['content']['application/json']['schema'] ?? null;
}

function inData(array $schema): array
{
    return ['type' => 'object', 'properties' => ['data' => $schema]];
}

afterEach(fn () => JsonResource::wrap('data'));

it('documents the resource of a union with JsonResponse', function () {
    expect(successSchema(InlineController::class, 'union'))->toBe(inData(NOTE_REF));
});

it('offers each resource of a wider union', function () {
    expect(successSchema(InlineController::class, 'twoResources'))
        ->toBe(['oneOf' => [inData(NOTE_REF), inData(TAG_REF)]]);
});

it('puts a returned resource under the key Laravel wraps it in', function () {
    expect(successSchema(InlineController::class, 'concrete'))->toBe(inData(NOTE_REF));
});

it('leaves a resource bare when wrapping is turned off', function () {
    JsonResource::withoutWrapping();

    expect(successSchema(InlineController::class, 'concrete'))->toBe(NOTE_REF);
});

it('follows the resource class a base controller was given', function (string $method) {
    expect(successSchema(NoteController::class, $method))->toBe(inData(NOTE_REF));
})->with(['show', 'update', 'columns']);

it('uses the status code the action sets on the resource', function () {
    expect(successSchema(NoteController::class, 'store', '201'))->toBe(inData(NOTE_REF))
        ->and(handlerResponses(NoteController::class, 'store'))->not->toHaveKey('200')
        ->and(handlerResponses(NoteController::class, 'store')['201']['description'])->toBe('Created')
        ->and(successSchema(InlineController::class, 'jsonResource', '202'))->toBe(NOTE_REF);
});

it('documents a collection, with pagination only when the action paginates', function () {
    $list = ['type' => 'array', 'items' => NOTE_REF];

    expect(successSchema(NoteController::class, 'all'))->toBe(inData($list))
        ->and(successSchema(NoteController::class, 'index')['properties'])->toBe([
            'data' => $list,
            'meta' => ['$ref' => '#/components/schemas/PaginationMeta'],
            'links' => ['$ref' => '#/components/schemas/PaginationLinks'],
        ]);
});

it('offers every resource the branches of an action return', function () {
    expect(successSchema(InlineController::class, 'branches'))
        ->toBe(['oneOf' => [inData(TAG_REF), inData(NOTE_REF)]]);
});

it('claims nothing when a resource is only part of the payload', function (string $method) {
    expect(handlerResponses(InlineController::class, $method)['200'])->toBe(['description' => 'OK']);
})->with(['nested', 'inClosure', 'plain']);

it('reads a resource class from a promoted parameter default', function () {
    expect(successSchema(PropertyController::class, 'fromDefault'))->toBe(inData(TAG_REF));
});

it('follows an action that returns the result of its parent', function () {
    expect(successSchema(ChildController::class, 'store', '201'))->toBe(inData(NOTE_REF));
});

it('does not wrap a collection class that builds its own payload', function () {
    expect(successSchema(PropertyController::class, 'ownShape'))->toBe(['$ref' => '#/components/schemas/NoteList']);
});

it('keeps null in a nullable resource return', function () {
    expect(successSchema(PropertyController::class, 'nullable'))
        ->toBe(['type' => ['object', 'null'], 'properties' => ['data' => NOTE_REF]]);
});

it('claims nothing for a return expression it cannot follow', function (string $method) {
    expect(successSchema(PropertyController::class, $method))->toBeNull();
})->with(['viaMethod', 'reshaped']);
