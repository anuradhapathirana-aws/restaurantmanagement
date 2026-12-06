<?php

namespace App\Core\Http\Controllers;

use App\Core\Http\Resources\TerminalConfigResource;
use App\Core\Terminals\CurrentTerminal;
use Illuminate\Http\Request;

final class TerminalConfigController
{
    public function __invoke(Request $request): TerminalConfigResource
    {
        $terminal = CurrentTerminal::of($request);
        $terminal->load('outlet.orderTypes');

        return new TerminalConfigResource($terminal);
    }
}
