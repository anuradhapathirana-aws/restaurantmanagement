<?php

namespace App\Core\Numbering\Actions;

use App\Core\Models\DocumentSequence;
use App\Core\Models\Terminal;
use App\Core\Numbering\DocumentType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Take the next number of a document, e.g. "B01-001087".
 *
 * The sequence row is locked (lockForUpdate) only to read and raise it. Call it inside
 * the transaction that creates the document, so a rolled-back document gives its
 * number back. Receipt numbers carry the terminal's bill prefix, so they stay unique
 * when terminals work offline (CLAUDE.md, bill numbers).
 */
final class TakeNumber
{
    /**
     * @param  Model|null  $scope  the Terminal (receipts) or the station (kitchen tickets); null for global numbers
     * @param  string|null  $prefix  only for a new station sequence, e.g. "KOT-"
     */
    public function handle(DocumentType $type, ?Model $scope = null, ?string $prefix = null): string
    {
        $scopeType = $type->scopeType();
        if (($scopeType === 'global') !== ($scope === null)) {
            throw new InvalidArgumentException("A {$type->value} number needs ".($scope === null ? "a {$scopeType}." : 'no scope.'));
        }

        $scopeId = $scope === null ? '' : (string) $scope->getKey();
        $prefix ??= $type->defaultPrefix()
            ?? ($scope instanceof Terminal ? "{$scope->bill_prefix}-" : throw new InvalidArgumentException("A {$type->value} number needs its prefix."));

        return DB::transaction(function () use ($type, $scopeType, $scopeId, $prefix): string {
            DocumentSequence::query()->insertOrIgnore([
                'id' => (string) Str::ulid(),
                'doc_type' => $type->value,
                'scope_type' => $scopeType,
                'scope_id' => $scopeId,
                'prefix' => $prefix,
                'padding' => $type->padding(),
                'next_number' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $sequence = DocumentSequence::query()
                ->where('doc_type', $type->value)
                ->where('scope_type', $scopeType)
                ->where('scope_id', $scopeId)
                ->lockForUpdate()
                ->firstOrFail();

            $number = $sequence->next_number;
            $sequence->increment('next_number');

            return $sequence->prefix.str_pad((string) $number, $sequence->padding, '0', STR_PAD_LEFT);
        });
    }

    /**
     * The number the next handle() of a global sequence will give, without taking it, e.g. the
     * X report's "X-0042" for the shift that will close as Z-0042 (F11 D4).
     */
    public function peek(DocumentType $type): string
    {
        if ($type->scopeType() !== 'global') {
            throw new InvalidArgumentException("Only global numbers can be read ahead, not {$type->value}.");
        }

        $sequence = DocumentSequence::query()->where('doc_type', $type->value)->where('scope_type', 'global')->where('scope_id', '')->first();

        return ($sequence->prefix ?? $type->defaultPrefix()).str_pad((string) ($sequence->next_number ?? 1), $sequence->padding ?? $type->padding(), '0', STR_PAD_LEFT);
    }
}
