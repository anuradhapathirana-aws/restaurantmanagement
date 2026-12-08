<?php

namespace App\Modules\Billing\Http\Controllers;

use App\Modules\Billing\Enums\ReasonContext;
use App\Modules\Billing\Models\Reason;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/reasons: the active reason chips of each dialog, in order, for the terminal to cache
 * (spec §9). {discount: [{id, label}], void_line: [...], ...}
 */
final class ReasonsController
{
    public function __invoke(): JsonResponse
    {
        $reasons = Reason::query()->where('is_active', true)->orderBy('sort')->orderBy('label')->get(['id', 'context', 'label']);

        $byContext = [];
        foreach (ReasonContext::cases() as $context) {
            $byContext[$context->value] = $reasons->where('context', $context)
                ->map(fn (Reason $r): array => ['id' => $r->getKey(), 'label' => $r->label])->values()->all();
        }

        return response()->json(['data' => $byContext]);
    }
}
