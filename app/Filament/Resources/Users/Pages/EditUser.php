<?php

declare(strict_types=1);

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

/** Profile fields only; the form has no role/branch/password inputs on edit. */
class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $record->fill(array_intersect_key($data, array_flip(['name', 'email', 'phone'])))->save();

        return $record;
    }

    protected function getHeaderActions(): array
    {
        return [UserResource::assignAction(), UserResource::toggleActiveAction()];
    }
}
