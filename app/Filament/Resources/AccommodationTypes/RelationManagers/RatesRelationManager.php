<?php

declare(strict_types=1);

namespace App\Filament\Resources\AccommodationTypes\RelationManagers;

use App\Filament\Support\AuthorizesThroughOwner;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Seasonal and special-date nightly prices. Highest priority wins on overlap; otherwise base price. */
class RatesRelationManager extends RelationManager
{
    use AuthorizesThroughOwner;

    protected static string $relationship = 'rates';

    protected static ?string $title = 'Giá theo mùa & ngày đặc biệt';

    private const WEEKDAYS = [1 => 'Thứ 2', 2 => 'Thứ 3', 3 => 'Thứ 4', 4 => 'Thứ 5', 5 => 'Thứ 6', 6 => 'Thứ 7', 0 => 'Chủ nhật'];

    public function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->required()->maxLength(120)->columnSpanFull(),
            DatePicker::make('starts_on')->label('Đêm đầu tiên')->required()->native(false),
            DatePicker::make('ends_on')->label('Đêm cuối')->required()->native(false)->afterOrEqual('starts_on'),
            TextInput::make('nightly_price')->numeric()->minValue(0)->maxValue(999999999)->suffix('₫')->required(),
            TextInput::make('priority')->numeric()->integer()->default(10)->required()
                ->helperText('Giá có độ ưu tiên cao hơn được áp dụng khi trùng ngày (VD: lễ 20, mùa 10, cuối tuần 5).'),
            CheckboxList::make('weekdays')->label('Chỉ áp dụng các đêm (không bắt buộc)')->options(self::WEEKDAYS)->columns(7)->columnSpanFull(),
            Toggle::make('uses_policy_weekend')->label('Dùng ngày cuối tuần theo quy tắc đặt phòng')
                ->helperText('Khi bật, chỉ áp dụng vào ngày cuối tuần của chi nhánh. Mức giá theo ngày hoặc theo mùa được ưu tiên.'),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('starts_on')
            ->columns([
                TextColumn::make('name')->weight('medium'),
                TextColumn::make('starts_on')->label('Từ')->date('d M Y'),
                TextColumn::make('ends_on')->label('Đến')->date('d M Y'),
                TextColumn::make('weekdays')->label('Số đêm')->formatStateUsing(fn ($state) => $state ? collect((array) $state)->map(fn ($d) => self::WEEKDAYS[(int) $d] ?? $d)->join(', ') : 'Mọi đêm')->default('Mọi đêm'),
                TextColumn::make('nightly_price')->formatStateUsing(fn ($state) => format_money($state)),
                TextColumn::make('priority')->alignCenter(),
            ])
            ->headerActions([CreateAction::make()->label('Thêm giá')])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }
}
