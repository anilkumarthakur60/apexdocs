<?php

declare(strict_types=1);

namespace ApexDocs\Tests\Fixtures\Crud;

use ApexDocs\Tests\Fixtures\Crud\Requests\NoteColour;
use ApexDocs\Tests\Fixtures\Crud\Requests\StoreNoteRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/** One method per way of writing a validation call or a response in the action itself. */
final class InlineController
{
    private const MAX = 40;

    public function onRequest(Request $request): void
    {
        $request->validate([
            'name' => 'required|string|max:120',
            'size' => ['nullable', 'integer', 'min:1'],
            'items' => 'required|array',
            'items.*.id' => ['required', 'integer'],
        ]);
    }

    public function onHelper(): string
    {
        return (string) request()->validate(['email' => ['required', 'email']])['email'];
    }

    public function onController(Request $request): void
    {
        $this->validate($request, ['code' => 'required|digits:6']);
    }

    public function withBag(Request $request): void
    {
        $request->validateWithBag('login', ['code' => 'required|string']);
    }

    public function onFacade(Request $request): void
    {
        Validator::make($request->all(), ['code' => 'required|string'])->validate();
    }

    public function onOtherData(Request $request): void
    {
        Validator::make(['file' => 1], ['file' => 'required|string'])->validate();
    }

    public function onUnrelatedObject(object $form): void
    {
        $form->validate(['secret' => 'required']);
    }

    public function dynamic(Request $request, string $table): void
    {
        $request->validate([
            'a' => 'required|string|exists:'.$table,
            'b' => ['required', 'integer', "exists:{$table},id", Rule::unique($table)->ignore(1)],
            'c' => ['required', 'string', 'max:'.self::MAX, function ($attribute, $value, $fail) {
                $fail('no');
            }],
            'd' => ['required', $table === 'x' ? 'string' : 'integer'],
            $table => 'required',
        ]);
    }

    public function ruleObjects(Request $request): void
    {
        $request->validate([
            'in' => ['required', Rule::in(['a', 'b'])],
            'enum' => ['required', Rule::enum(NoteColour::class)],
            'password' => ['required', Password::min(10)],
        ]);
    }

    public function fromVariable(Request $request): void
    {
        $rules = ['name' => 'required|string'];

        $request->validate($rules);
    }

    public function fromRulesMethod(Request $request): void
    {
        $request->validate($this->rules());
    }

    private function rules(): array
    {
        return ['name' => 'required|string'];
    }

    public function viaHelper(Request $request): void
    {
        $this->validated($request);
    }

    private function validated(Request $request): array
    {
        return $request->validate(['name' => 'required|string']);
    }

    public function conditional(Request $request): void
    {
        $request->validate(['kind' => 'required|string']);

        if ($request->input('kind') === 'card') {
            $request->validate(['card' => 'required|string']);
        }
    }

    public function insideTry(Request $request): void
    {
        try {
            $request->validate(['name' => 'required|string']);
        } catch (\Exception) {
        }
    }

    public function resolved(): void
    {
        app(StoreNoteRequest::class)->validated();
    }

    public function recursive(Request $request): void
    {
        $this->recursive($request);
    }

    // ── Responses ─────────────────────────────────────────────────────────

    public function union(): JsonResponse|NoteResource
    {
        return new NoteResource(1);
    }

    public function twoResources(): JsonResponse|NoteResource|TagResource
    {
        return new NoteResource(1);
    }

    public function concrete(): NoteResource
    {
        return new NoteResource(1);
    }

    public function nested(): JsonResponse
    {
        return response()->json(['note' => new NoteResource(1), 'token' => 'x']);
    }

    public function jsonResource(): JsonResponse
    {
        return response()->json(new NoteResource(1), 202);
    }

    public function inClosure(): JsonResponse
    {
        $build = function () {
            return new NoteResource(1);
        };
        $build();

        return response()->json([]);
    }

    public function branches(bool $tag): JsonResource
    {
        if ($tag) {
            return new TagResource(1);
        }

        return NoteResource::make(1);
    }

    public function plain(): JsonResponse
    {
        return response()->json(['ok' => true]);
    }
}
