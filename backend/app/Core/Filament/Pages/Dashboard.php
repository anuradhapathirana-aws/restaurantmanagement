<?php

namespace App\Core\Filament\Pages;

use App\Models\User;
use Filament\Pages\Dashboard as BaseDashboard;

/**
 * The panel's home page. A storekeeper sees only the Inventory group (inventory-plan §11), so
 * for them it is not in the sidebar and sends them on to their first screen.
 */
class Dashboard extends BaseDashboard
{
    public static function shouldRegisterNavigation(): bool
    {
        return ! self::storekeeperOnly();
    }

    public function mount(): void
    {
        if (self::storekeeperOnly()) {
            $this->redirect((string) filament()->getCurrentOrDefaultPanel()->getRedirectUrl(), navigate: true);
        }
    }

    private static function storekeeperOnly(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->isStorekeeperOnly();
    }
}
