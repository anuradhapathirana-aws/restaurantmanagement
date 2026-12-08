<?php

namespace App\Modules\Menu\Http\Controllers;

use App\Core\Catalog\CatalogVersions;
use App\Core\Enums\CatalogKind;
use App\Core\Terminals\CurrentTerminal;
use App\Modules\Menu\Http\Resources\MenuResource;
use App\Modules\Menu\MenuForTerminal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * GET /api/menu: the outlet's menu for the terminal's cache. The ETag is the menu version, so a
 * terminal whose cache is current gets 304 with no body.
 */
final class MenuController
{
    public function __invoke(Request $request, CatalogVersions $versions, MenuForTerminal $menu): JsonResponse|Response
    {
        $terminal = CurrentTerminal::of($request);
        $version = $versions->version((string) $terminal->outlet_id, CatalogKind::Menu);
        $terminal->recordMenuVersion($version);
        $etag = '"menu-'.$terminal->outlet_id.'-'.$version.'"';

        if (in_array($etag, $request->getETags(), true)) {
            return response()->noContent(304)->setEtag(trim($etag, '"'));
        }

        return MenuResource::make($menu->build($terminal, $version))->response($request)->setEtag(trim($etag, '"'));
    }
}
