<?php

namespace App\Modules\Inventory\Policies;

use App\Models\User;
use App\Modules\Inventory\Enums\CountStatus;
use App\Modules\Inventory\Enums\StockDocStatus;
use App\Modules\Inventory\Enums\TransferStatus;
use App\Modules\Inventory\Models\StockCount;
use App\Modules\Inventory\Models\StockTransfer;
use Illuminate\Database\Eloquent\Model;

/**
 * Stock documents (inventory-plan §11): anyone with inventory.view sees them; each kind has the
 * permission that makes, changes, posts and cancels it. Only a draft (a transfer: a request) can
 * be edited. Nothing is deleted: a draft is cancelled.
 */
abstract class StockDocumentPolicy
{
    /** e.g. inventory.receive */
    abstract public static function permission(): string;

    public function viewAny(User $user): bool
    {
        return $user->can('inventory.view');
    }

    public function view(User $user, Model $document): bool
    {
        return $user->can('inventory.view');
    }

    public function create(User $user): bool
    {
        return $user->can(static::permission());
    }

    public function update(User $user, Model $document): bool
    {
        return $user->can(static::permission()) && self::isOpen($document);
    }

    public function delete(User $user, Model $document): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public static function isOpen(Model $document): bool
    {
        return match (true) {
            $document instanceof StockTransfer => $document->status === TransferStatus::Requested,
            $document instanceof StockCount => $document->status === CountStatus::Counting,
            default => $document->getAttribute('status') === StockDocStatus::Draft,
        };
    }
}
