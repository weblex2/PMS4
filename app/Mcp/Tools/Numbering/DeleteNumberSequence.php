<?php

namespace App\Mcp\Tools\Numbering;

use App\Actions\Numbering\DeleteNumberSequence as DeleteNumberSequenceAction;
use App\Mcp\Tools\AdminOnly;
use App\Mcp\Tools\PmsTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Deletes a number range that has not issued any number yet (admins only).')]
class DeleteNumberSequence extends PmsTool
{
    use AdminOnly;

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->required(),
        ];
    }

    protected function execute(Request $request, DeleteNumberSequenceAction $delete): ResponseFactory
    {
        $id = (int) $request->validate(['id' => ['required', 'integer']])['id'];
        $delete->handle($request->user(), $id);

        return Response::structured(['data' => ['id' => $id, 'deleted' => true]]);
    }
}
