<?php

declare(strict_types=1);

use ApexDocs\Bridge\Laravel\RuleParser;
use ApexDocs\Bridge\Laravel\ValidationExtractor;
use ApexDocs\Route\Route;
use ApexDocs\Tests\Fixtures\Crud\ChildController;
use ApexDocs\Tests\Fixtures\Crud\InlineController;
use ApexDocs\Tests\Fixtures\Crud\NoteController;
use ApexDocs\Tests\Fixtures\Crud\PropertyController;

/*
 * Request bodies for actions without a type-hinted FormRequest: rules written
 * in the action, and a FormRequest handed to a base controller as a class
 * string. Both are read from source; the action itself is never run.
 */

function handlerBody(string $class, string $method): ?array
{
    return (new ValidationExtractor(new RuleParser))->extract(
        new ReflectionMethod($class, $method),
        new Route(['POST'], '/x', $class.'@'.$method),
    );
}

function handlerSchema(string $method, string $class = InlineController::class): array
{
    return handlerBody($class, $method)['content']['application/json']['schema'] ?? [];
}

it('reads $request->validate() in the action', function () {
    $schema = handlerSchema('onRequest');

    expect($schema['required'])->toBe(['name', 'items'])
        ->and($schema['properties']['name'])->toBe(['type' => 'string', 'maxLength' => 120])
        ->and($schema['properties']['size']['type'])->toBe(['integer', 'null'])
        ->and($schema['properties']['items']['items']['properties']['id']['type'])->toBe('integer')
        ->and(handlerBody(InlineController::class, 'onRequest')['required'])->toBeTrue();
});

it('reads the other ways of validating the request', function (string $method, string $field) {
    $schema = handlerSchema($method);

    expect(array_keys($schema['properties'] ?? []))->toBe([$field])
        ->and($schema['required'])->toBe([$field]);
})->with([
    'request() helper' => ['onHelper', 'email'],
    '$this->validate($request, …)' => ['onController', 'code'],
    'validateWithBag()' => ['withBag', 'code'],
    'Validator::make($request->all(), …)' => ['onFacade', 'code'],
    'rules in a variable' => ['fromVariable', 'name'],
    'rules from a method' => ['fromRulesMethod', 'name'],
    'validation in a helper method' => ['viaHelper', 'name'],
    'validation inside try' => ['insideTry', 'name'],
]);

it('ignores validation of something other than the request', function (string $method) {
    expect(handlerBody(InlineController::class, $method))->toBeNull();
})->with(['onOtherData', 'onUnrelatedObject']);

it('keeps the readable rules when others depend on runtime values', function () {
    $schema = handlerSchema('dynamic');

    expect(array_keys($schema['properties']))->toBe(['a', 'b', 'c', 'd'])
        ->and($schema['required'])->toBe(['a', 'b', 'c', 'd'])
        ->and($schema['properties']['b']['type'])->toBe('integer')
        ->and($schema['properties']['c'])->toBe(['type' => 'string', 'maxLength' => 40]);
});

it('reads rule objects built from literals', function () {
    $properties = handlerSchema('ruleObjects')['properties'];

    expect($properties['in']['enum'])->toBe(['a', 'b'])
        ->and($properties['enum']['enum'])->toBe(['red', 'blue'])
        ->and($properties['password']['minLength'])->toBe(10);
});

it('does not require a field that is validated only in one branch', function () {
    $schema = handlerSchema('conditional');

    expect(array_keys($schema['properties']))->toBe(['kind', 'card'])
        ->and($schema['required'])->toBe(['kind']);
});

it('reads a FormRequest resolved inside the action', function () {
    expect(handlerSchema('resolved')['properties'])->toHaveKeys(['title', 'store_only']);
});

it('reads the FormRequest an inherited action takes from the constructor', function () {
    $store = handlerSchema('store', NoteController::class);
    $update = handlerSchema('update', NoteController::class);

    expect(array_keys($store['properties']))->toBe(['title', 'store_only'])
        ->and($store['required'])->toBe(['title'])
        ->and(array_keys($update['properties']))->toBe(['title', 'update_only'])
        ->and($update)->not->toHaveKey('required');
});

it('resolves names in a trait against the file of the trait', function () {
    expect(handlerSchema('recolour', NoteController::class)['properties']['colour']['enum'])->toBe(['red', 'blue']);
});

it('documents nothing for an action that validates nothing', function (string $class, string $method) {
    expect(handlerBody($class, $method))->toBeNull();
})->with([
    [InlineController::class, 'recursive'],
    [InlineController::class, 'plain'],
    [NoteController::class, 'columns'],
]);

it('reads a class string from a property default without constructing the controller', function () {
    expect(handlerSchema('fromDefault', PropertyController::class)['properties'])->toHaveKey('store_only');
});

it('documents nothing when the action may use one of several FormRequests', function () {
    expect(handlerBody(PropertyController::class, 'ambiguous'))->toBeNull();
});

it('leaves out a list of choices it can only read in part', function () {
    expect(handlerSchema('partialChoices', PropertyController::class)['properties']['kind'])->toBe(['type' => 'string']);
});

it('combines the rules of an action with those of the parent it calls', function () {
    $schema = handlerSchema('store', ChildController::class);

    expect(array_keys($schema['properties']))->toBe(['captcha', 'title', 'store_only'])
        ->and($schema['required'])->toBe(['captcha', 'title']);
});
