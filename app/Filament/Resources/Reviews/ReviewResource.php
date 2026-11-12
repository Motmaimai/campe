<?php

declare(strict_types=1);

namespace App\Filament\Resources\Reviews;

use App\Enums\Review\ReviewStatus;
use App\Filament\NavigationGroup;
use App\Filament\Resources\Reviews\Pages\ListReviews;
use App\Filament\Support\DomainAction;
use App\Filament\Support\ScopedToUserBranches;
use App\Filament\Support\SentenceCaseLabels;
use App\Models\Review;
use App\Services\Review\ReviewService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class ReviewResource extends Resource
{
    use ScopedToUserBranches;
    use SentenceCaseLabels;

    protected static ?string $modelLabel = 'đánh giá';

    protected static ?string $pluralModelLabel = 'đánh giá';

    protected static ?string $navigationLabel = 'Đánh giá';

    protected static ?string $model = Review::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftRight;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Branch;

    protected static ?int $navigationSort = 4;

    public static function table(Table $table): Table
    {
        $moderate = fn (ReviewStatus $status, string $label, string $color, string $icon) => Action::make($status->value)
            ->label($label)->color($color)->icon($icon)
            ->visible(fn (Review $record) => $record->status !== $status && auth()->user()->can('moderate', $record))
            ->action(fn (Review $record) => DomainAction::run(
                fn () => app(ReviewService::class)->moderate(auth()->user(), $record, $status),
                "Review {$status->getLabel()}",
            ));

        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['branch:id,name', 'user:id,name', 'reservation:id,code']))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('rating')->formatStateUsing(fn (int $state) => str_repeat('★', $state).str_repeat('☆', 5 - $state))->color('warning'),
                TextColumn::make('body')->label('Đánh giá')->wrap()->limit(160)->description(fn (Review $r) => $r->title),
                TextColumn::make('user.name')->label('Khách lưu trú')->description(fn (Review $r) => 'Lưu trú '.$r->reservation?->code),
                TextColumn::make('branch.name')->label('Chi nhánh'),
                TextColumn::make('status')->badge(),
            ])
            ->filters([SelectFilter::make('status')->options(ReviewStatus::class)->default(ReviewStatus::Pending->value)])
            ->recordActions([
                $moderate(ReviewStatus::Published, 'Xuất bản', 'success', 'heroicon-o-check'),
                $moderate(ReviewStatus::Rejected, 'Từ chối', 'danger', 'heroicon-o-x-mark'),
            ])
            ->emptyStateHeading('Chưa có đánh giá')
            ->emptyStateDescription('Khách có thể đánh giá sau khi trả phòng.');
    }

    public static function getPages(): array
    {
        return ['index' => ListReviews::route('/')];
    }
}
