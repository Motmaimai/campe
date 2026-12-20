<?php

declare(strict_types=1);

namespace App\Filament\Resources\Commissions;

use App\Enums\Reservation\ReservationStatus;
use App\Enums\Staff\CommissionSource;
use App\Enums\Staff\CommissionStatus;
use App\Enums\Staff\ReferralChannel;
use App\Filament\NavigationGroup;
use App\Filament\Resources\Commissions\Pages\ListCommissions;
use App\Filament\Support\DomainAction;
use App\Filament\Support\ScopedToUserBranches;
use App\Filament\Support\SentenceCaseLabels;
use App\Models\Commission;
use App\Services\Performance\ReferralService;
use App\Support\BranchScope;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;
use UnitEnum;

/**
 * Referral commissions of staff: review claims, approve after check-out,
 * reject, and record payouts. Every change goes through ReferralService.
 */
class CommissionResource extends Resource
{
    use ScopedToUserBranches;
    use SentenceCaseLabels;

    protected static ?string $model = Commission::class;

    protected static ?string $modelLabel = 'hoa hồng';

    protected static ?string $pluralModelLabel = 'hoa hồng giới thiệu';

    protected static ?string $navigationLabel = 'Hoa hồng giới thiệu';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGift;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Finance;

    protected static ?int $navigationSort = 5;

    public static function getNavigationBadge(): ?string
    {
        $user = auth()->user();
        if ($user === null) {
            return null;
        }
        $count = Commission::query()->forUserScope($user)->where('status', CommissionStatus::Pending->value)
            ->whereHas('reservation', fn ($query) => $query->where('status', ReservationStatus::CheckedOut->value))->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function table(Table $table): Table
    {
        $decide = fn (Commission $record): bool => (bool) auth()->user()?->can('decide', $record);

        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['branch:id,name', 'user:id,name', 'reservation:id,code,status,check_in,check_out,guest_name', 'referralLink:id,code']))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('user.name')->label('Nhân viên')->searchable()
                    ->description(fn (Commission $r) => $r->branch?->name),
                TextColumn::make('reservation.code')->label('Đặt chỗ')->searchable()
                    ->description(fn (Commission $r) => $r->reservation?->guest_name.' · '.$r->reservation?->check_in?->format('d/m').'–'.$r->reservation?->check_out?->format('d/m/Y')),
                TextColumn::make('reservation.status')->label('Trạng thái lưu trú')->badge(),
                TextColumn::make('channel')->label('Kênh')
                    ->description(fn (Commission $r) => $r->source->getLabel().($r->referralLink ? ' · '.$r->referralLink->code : '')),
                TextColumn::make('base_amount')->label('Giá trị đặt chỗ')->money('VND')->alignEnd(),
                TextColumn::make('amount')->label('Hoa hồng')->money('VND')->alignEnd()->weight('bold')
                    ->description(fn (Commission $r) => ($r->rate + 0).'%'),
                TextColumn::make('status')->label('Trạng thái')->badge()
                    ->description(fn (Commission $r) => $r->payout_reference ? 'Chi: '.$r->payout_reference : $r->decision_note),
                TextColumn::make('note')->label('Khai báo / lý do')->limit(80)->wrap()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')->label('Ghi nhận')->since()->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Trạng thái')->options(CommissionStatus::class),
                SelectFilter::make('source')->label('Nguồn')->options(CommissionSource::class),
                SelectFilter::make('channel')->label('Kênh')->options(ReferralChannel::class),
                SelectFilter::make('branch_id')->label('Chi nhánh')->options(fn () => BranchScope::options(auth()->user()))
                    ->visible(fn () => count(BranchScope::options(auth()->user())) > 1),
            ])
            ->recordActions([
                Action::make('approve')->label('Duyệt')->color('success')->icon('heroicon-o-check')
                    ->visible(fn (Commission $r) => $r->status === CommissionStatus::Pending && $decide($r))
                    ->modalDescription(fn (Commission $r) => 'Duyệt '.$r->amountMoney()->format().' cho '.$r->user->name.'. Chỉ duyệt được khi khách đã trả phòng.')
                    ->schema([Textarea::make('note')->label('Ghi chú (không bắt buộc)')->maxLength(500)])
                    ->action(fn (Commission $record, array $data) => DomainAction::run(
                        fn () => app(ReferralService::class)->approve(auth()->user(), $record, $data['note'] ?? null),
                        'Đã duyệt hoa hồng',
                    )),
                Action::make('reject')->label('Không duyệt')->color('danger')->icon('heroicon-o-x-mark')
                    ->visible(fn (Commission $r) => in_array($r->status, [CommissionStatus::Pending, CommissionStatus::Approved], true) && $decide($r))
                    ->schema([Textarea::make('reason')->label('Lý do (nhân viên sẽ thấy)')->required()->maxLength(500)])
                    ->action(fn (Commission $record, array $data) => DomainAction::run(
                        fn () => app(ReferralService::class)->reject(auth()->user(), $record, $data['reason']),
                        'Đã ghi nhận không duyệt',
                    )),
                Action::make('pay')->label('Đã chi')->color('primary')->icon('heroicon-o-banknotes')
                    ->visible(fn (Commission $r) => $r->status === CommissionStatus::Approved && $decide($r))
                    ->schema([TextInput::make('reference')->label('Chứng từ chi (kỳ lương, phiếu chi…)')->required()->maxLength(64)])
                    ->action(fn (Commission $record, array $data) => DomainAction::run(
                        fn () => app(ReferralService::class)->markPaid(auth()->user(), $record, $data['reference']),
                        'Đã ghi nhận chi hoa hồng',
                    )),
            ])
            ->toolbarActions([
                BulkAction::make('payMany')->label('Đánh dấu đã chi')->icon('heroicon-o-banknotes')
                    ->schema([TextInput::make('reference')->label('Chứng từ chi (kỳ lương, phiếu chi…)')->required()->maxLength(64)])
                    ->deselectRecordsAfterCompletion()
                    ->action(function (Collection $records, array $data): void {
                        $records = $records->filter(fn (Commission $r) => $r->status === CommissionStatus::Approved && auth()->user()->can('decide', $r));
                        DomainAction::run(function () use ($records, $data): void {
                            foreach ($records as $record) {
                                app(ReferralService::class)->markPaid(auth()->user(), $record, $data['reference']);
                            }
                        }, 'Đã ghi nhận chi '.$records->count().' khoản hoa hồng');
                    }),
            ])
            ->emptyStateHeading('Chưa có hoa hồng giới thiệu')
            ->emptyStateDescription('Nhân viên tạo link giới thiệu trong mục "Hiệu suất & hoa hồng" của cổng nhân viên.');
    }

    public static function getPages(): array
    {
        return ['index' => ListCommissions::route('/')];
    }
}
