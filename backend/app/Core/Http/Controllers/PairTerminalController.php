<?php

namespace App\Core\Http\Controllers;

use App\Core\Http\Requests\PairTerminalRequest;
use App\Core\Terminals\Actions\PairTerminal;
use Illuminate\Http\JsonResponse;

final class PairTerminalController
{
    public function __invoke(PairTerminalRequest $request, PairTerminal $pair): JsonResponse
    {
        ['terminal' => $terminal, 'token' => $token] = $pair->handle(
            $request->string('code')->toString(),
            $request->string('device_name')->toString(),
        );

        return response()->json([
            'data' => [
                'token' => $token,
                'terminal' => ['id' => $terminal->getKey(), 'code' => $terminal->code, 'name' => $terminal->name],
            ],
        ], 201);
    }
}
