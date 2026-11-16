<?php

namespace App\Filament;

use Filament\Resources\Resource;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * Base for every admin screen: who may open it, whether it can be edited, and its menu group.
 * Operational records (bookings, trips, payments...) are read-only here; they change only
 * through the app's own actions so money and seats stay consistent. Nothing is deleted from the panel.
 */
abstract class AdminResource extends Resource
{
    /** Admin roles allowed in, besides super_admin. */
    protected static array $roles = [];

    protected static bool $readOnly = true;

    protected static ?string $group = null;

    public static function canAccess(): bool
    {
        return auth('admin')->user()?->hasAnyRole(['super_admin', ...static::$roles]) ?? false;
    }

    public static function getNavigationGroup(): ?string
    {
        return static::$group;
    }

    /** Every page, button and bulk action in Filament asks here. */
    public static function getAuthorizationResponse(string|UnitEnum $action, ?Model $record = null): Response
    {
        $action = $action instanceof UnitEnum ? $action->name : $action;

        $allowed = static::canAccess() && match ($action) {
            'viewAny', 'view' => true,
            'create', 'update' => ! static::$readOnly,
            default => false,
        };

        return $allowed ? Response::allow() : Response::deny();
    }
}
