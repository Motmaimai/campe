<?php

declare(strict_types=1);

namespace App\Filament\Resources\Commissions\Pages;

use App\Enums\Staff\ReferralChannel;
use App\Filament\Resources\Commissions\CommissionResource;
use App\Filament\Support\DomainAction;
use App\Models\Branch;
use App\Models\Reservation;
use App\Models\User;
use App\Services\Performance\ReferralService;
use App\Support\BranchScope;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Utilities\Get;

class ListCommissions extends ListRecords
{
    protected static string $resource = CommissionResource::class;

    public function mount(): void
    {
        parent::mount();
        // Bookings lost without a reservation activity (e.g. quiet no-shows) stop counting.
        foreach (BranchScope::options(auth()->user()) as $id => $name) {
            app(ReferralService::class)->reconcile(Branch::query()->findOrFail($id));
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('assign')->label('Ghi nhận thủ công')->icon('heroicon-o-user-plus')->color('gray')
                ->modalDescription('Dùng khi khách đặt qua điện thoại/nhắn tin sau khi được nhân viên tư vấn, nên không có mã giới thiệu.')
                ->schema([
                    Select::make('branch_id')->label('Chi nhánh')->options(fn () => BranchScope::options(auth()->user()))
                        ->default(fn () => BranchScope::defaultBranchId(auth()->user()))->required()->live(),
                    TextInput::make('reservation')->label('Mã đặt chỗ')->required()->maxLength(20),
                    Select::make('user_id')->label('Nhân viên được ghi nhận')->required()->searchable()
                        ->options(fn (Get $get) => filled($get('branch_id'))
                            ? app(ReferralService::class)->earners(BranchScope::resolve(auth()->user(), $get('branch_id')))->pluck('name', 'id')
                            : []),
                    Select::make('channel')->label('Kênh')->options(ReferralChannel::class)->default(ReferralChannel::Direct->value)->required(),
                    Textarea::make('note')->label('Lý do ghi nhận')->required()->maxLength(1000),
                ])
                ->action(function (array $data): void {
                    $branch = BranchScope::resolve(auth()->user(), $data['branch_id']);
                    $reservation = Reservation::query()->where('branch_id', $branch->id)->where('code', strtoupper(trim($data['reservation'])))->first();
                    if ($reservation === null) {
                        Notification::make()->title('Không tìm thấy đặt chỗ này tại chi nhánh đã chọn.')->danger()->send();

                        return;
                    }
                    DomainAction::run(
                        fn () => app(ReferralService::class)->assign(auth()->user(), $reservation, User::query()->findOrFail($data['user_id']), ReferralChannel::from($data['channel']), $data['note']),
                        'Đã ghi nhận hoa hồng',
                    );
                }),
        ];
    }
}
