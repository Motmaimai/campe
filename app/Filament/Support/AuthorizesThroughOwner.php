<?php

declare(strict_types=1);

namespace App\Filament\Support;

use Illuminate\Database\Eloquent\Model;

/**
 * Relation managers for child records (hours, images, units, rates, hotspots…)
 * are authorized by the owner record: whoever may update the owner may manage
 * its children. Bulk and destructive-at-scale operations are always disabled.
 */
trait AuthorizesThroughOwner
{
    /** Owner-policy ability used for writes; override per relation manager if needed. */
    protected static string $ownerAbility = 'update';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return (bool) auth()->user()?->can('view', $ownerRecord);
    }

    protected function ownerAllows(): bool
    {
        return (bool) auth()->user()?->can(static::$ownerAbility, $this->getOwnerRecord());
    }

    protected function canViewAny(): bool
    {
        return (bool) auth()->user()?->can('view', $this->getOwnerRecord());
    }

    protected function canView(Model $record): bool
    {
        return $this->canViewAny();
    }

    protected function canCreate(): bool
    {
        return $this->ownerAllows();
    }

    protected function canEdit(Model $record): bool
    {
        return $this->ownerAllows();
    }

    protected function canDelete(Model $record): bool
    {
        return $this->ownerAllows();
    }

    protected function canAttach(): bool
    {
        return $this->ownerAllows();
    }

    protected function canDetach(Model $record): bool
    {
        return $this->ownerAllows();
    }

    protected function canAssociate(): bool
    {
        return false;
    }

    protected function canDissociate(Model $record): bool
    {
        return false;
    }

    protected function canDeleteAny(): bool
    {
        return false;
    }

    protected function canDetachAny(): bool
    {
        return false;
    }

    protected function canReorder(): bool
    {
        return $this->ownerAllows();
    }
}
