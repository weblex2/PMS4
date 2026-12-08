<?php

namespace App\Mcp\Tools\Numbering;

use App\Actions\Numbering\SaveNumberSequence as SaveNumberSequenceAction;
use App\Http\Resources\V1\NumberSequenceResource;
use App\Mcp\Tools\AdminOnly;
use App\Mcp\Tools\PmsTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Creates a number range, or changes the one given by id (admins only). With id only the sent fields change. It never draws a number.')]
class SaveNumberSequence extends PmsTool
{
    use AdminOnly;

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('Omit to create a new range.'),
            'key' => $schema->string()->description('a-z, 0-9 and _, required when creating.'),
            'house_id' => $schema->integer()->description('0 means company-wide (default when creating).'),
            'prefix' => $schema->string()->description('May contain {YEAR} or {YY}.'),
            'start_value' => $schema->integer(),
            'digits' => $schema->integer()->description('1 to 12.'),
            'reset' => $schema->string()->enum(['never', 'yearly']),
            'gapless' => $schema->boolean(),
            'is_active' => $schema->boolean(),
        ];
    }

    protected function execute(Request $request, SaveNumberSequenceAction $save): ResponseFactory
    {
        $id = $request->validate(['id' => ['sometimes', 'integer']])['id'] ?? null;
        $sequence = $save->handle($request->user(), Arr::except($request->all(), 'id'), $id === null ? null : (int) $id);

        return Response::structured(['data' => (new NumberSequenceResource($sequence))->resolve()]);
    }
}
