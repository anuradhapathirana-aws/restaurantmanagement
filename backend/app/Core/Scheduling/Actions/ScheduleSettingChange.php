<?php

namespace App\Core\Scheduling\Actions;

use App\Core\Enums\ChangeOrigin;
use App\Core\Enums\ScheduledChangeStatus;
use App\Core\Enums\SettingScope;
use App\Core\Models\ScheduledChange;
use App\Core\Settings\SettingsCatalogue;
use App\Core\Settings\SettingTarget;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Validation\ValidationException;

/**
 * Save a setting change with an "Apply from" time (configuration-plan §3.1a).
 * It is checked now and again when ApplyScheduledChanges applies it.
 */
final class ScheduleSettingChange
{
    public function __construct(private readonly SettingsCatalogue $catalogue) {}

    /** @throws ValidationException */
    public function handle(
        string $fullKey,
        mixed $value,
        CarbonInterface $applyAt,
        User $by,
        SettingScope $scope = SettingScope::Global,
        ?string $scopeRef = null,
        ChangeOrigin $origin = ChangeOrigin::Edge,
    ): ScheduledChange {
        $definition = $this->catalogue->definition($fullKey);
        if (! $definition->allows($scope)) {
            throw ValidationException::withMessages(['scope' => "{$definition->label} can't be set for one {$scope->getLabel()}."]);
        }
        if ($applyAt->isPast()) {
            throw ValidationException::withMessages(['apply_at' => 'Choose a time in the future, or save the change now.']);
        }

        $target = SettingTarget::resolve($scope, $scopeRef);

        return ScheduledChange::query()->create([
            'outlet_id' => $target->outletId,
            'target_type' => ScheduledChange::TARGET_SETTING,
            'payload' => [
                'key' => $fullKey,
                'value' => $definition->normalize($value),
                'scope' => $scope->value,
                'scope_ref' => $target->ref,
            ],
            'apply_at' => $applyAt,
            'status' => ScheduledChangeStatus::Pending,
            'origin' => $origin,
            'created_by' => $by->getKey(),
        ]);
    }
}
