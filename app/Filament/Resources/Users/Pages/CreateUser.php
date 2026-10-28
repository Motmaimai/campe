<?php

declare(strict_types=1);

namespace App\Filament\Resources\Users\Pages;

use App\Enums\User\UserRole;
use App\Filament\Resources\Users\UserResource;
use App\Services\Staff\BranchStaffService;
use App\Support\BranchScope;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        $role = UserRole::from($data['role']);
        $branch = $role->isBranchScoped() ? BranchScope::resolve(auth()->user(), $data['branch_id'] ?? null) : null;

        return app(BranchStaffService::class)->createMember(
            auth()->user(),
            ['name' => $data['name'], 'email' => $data['email'], 'phone' => $data['phone'] ?? null, 'password' => $data['password']],
            $role,
            $branch,
        );
    }
}
