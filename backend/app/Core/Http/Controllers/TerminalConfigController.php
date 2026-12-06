<?php

namespace App\Core\Http\Controllers;

use App\Core\Catalog\CatalogVersions;
use App\Core\Enums\CatalogKind;
use App\Core\Http\Resources\TerminalConfigResource;
use App\Core\Terminals\CurrentTerminal;
use Illuminate\Http\Request;

final class TerminalConfigController
{
    public function __invoke(Request $request, CatalogVersions $versions): TerminalConfigResource
    {
        $terminal = CurrentTerminal::of($request);
        $terminal->load('outlet.orderTypes');
        $terminal->recordSettingsVersion($versions->version((string) $terminal->outlet_id, CatalogKind::Settings));

        return new TerminalConfigResource($terminal);
    }
}
