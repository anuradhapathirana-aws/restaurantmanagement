<?php

namespace App\Core\Http\Controllers;

use App\Core\Settings\SettingsRepository;
use App\Core\Terminals\CurrentTerminal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * GET /api/terminal/settings?since={version}&outlet={id}: the terminal's settings, or 304 when
 * its cached version is still current (the reconnect and timer checks, architecture-plan §3.3).
 */
final class TerminalSettingsController
{
    public function __invoke(Request $request, SettingsRepository $repository): JsonResponse|Response
    {
        $terminal = CurrentTerminal::of($request);
        $settings = $repository->for($terminal);
        $terminal->recordSettingsVersion($settings->version);

        // Versions count per outlet, so a terminal moved to another outlet could hold the same number.
        $sameOutlet = ! $request->filled('outlet') || $request->string('outlet')->toString() === (string) $terminal->outlet_id;
        if ($sameOutlet && $request->filled('since') && $request->integer('since') === $settings->version) {
            return response()->noContent(304);
        }

        return response()->json(['data' => ['version' => $settings->version, 'values' => $settings->forTerminals()]]);
    }
}
