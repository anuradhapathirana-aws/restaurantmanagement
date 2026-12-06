<?php

namespace App\Core\Settings;

use App\Core\Enums\SettingScope;
use App\Core\Models\Outlet;
use App\Core\Models\Terminal;
use Illuminate\Validation\ValidationException;

/** Where a setting value is written: the whole installation, one outlet or one terminal. */
final readonly class SettingTarget
{
    /**
     * @param  string|null  $outletId  the outlet whose terminals are affected; null = every outlet
     */
    private function __construct(
        public SettingScope $scope,
        public string $ref,
        public ?string $outletId,
    ) {}

    /** @throws ValidationException */
    public static function resolve(SettingScope $scope, ?string $ref): self
    {
        return match ($scope) {
            SettingScope::Global => new self($scope, '', null),
            SettingScope::Outlet => Outlet::query()->whereKey((string) $ref)->exists()
                ? new self($scope, (string) $ref, (string) $ref)
                : throw ValidationException::withMessages(['scope_ref' => 'That outlet does not exist.']),
            SettingScope::Terminal => ($outletId = Terminal::query()->whereKey((string) $ref)->value('outlet_id')) !== null
                ? new self($scope, (string) $ref, (string) $outletId)
                : throw ValidationException::withMessages(['scope_ref' => 'That terminal does not exist.']),
        };
    }
}
