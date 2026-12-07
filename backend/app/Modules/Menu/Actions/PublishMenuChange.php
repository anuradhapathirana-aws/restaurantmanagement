<?php

namespace App\Modules\Menu\Actions;

use App\Core\Catalog\Actions\BumpCatalogVersion;
use App\Core\Enums\CatalogKind;
use App\Modules\Menu\Events\MenuChanged;

/**
 * Every menu save ends here, inside its transaction: bump the menu version of every outlet
 * (the menu is one per installation) and tell the terminals after commit.
 */
final class PublishMenuChange
{
    public function __construct(private readonly BumpCatalogVersion $bumpVersion) {}

    public function handle(): void
    {
        foreach ($this->bumpVersion->handle(CatalogKind::Menu) as $outletId => $version) {
            MenuChanged::dispatch($outletId, $version);
        }
    }
}
