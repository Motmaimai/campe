<?php

declare(strict_types=1);

namespace App\Filament\Resources\AuditLogs;

use App\Filament\NavigationGroup;
use App\Filament\Resources\AuditLogs\Pages\ListAuditLogs;
use App\Models\AuditLog;
use App\Models\Branch;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\KeyValueEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class AuditLogResource extends Resource
{
    protected static ?string $model = AuditLog::class;

    protected static ?string $navigationLabel = 'Audit log';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Platform;

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            TextEntry::make('action'),
            TextEntry::make('user.name')->label('By')->placeholder('System'),
            TextEntry::make('branch.name')->placeholder('—'),
            TextEntry::make('auditable_type')->label('Subject')->formatStateUsing(fn ($state, AuditLog $r) => $state ? "{$state} #{$r->auditable_id}" : '—'),
            TextEntry::make('ip_address')->placeholder('—'),
            TextEntry::make('created_at')->dateTime('d M Y H:i:s', config('campe.display_timezone')),
            KeyValueEntry::make('properties')->columnSpanFull()
                ->state(fn (AuditLog $r) => collect($r->properties ?? [])->map(fn ($v) => is_scalar($v) || $v === null ? (string) $v : json_encode($v))->all()),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['user:id,name', 'branch:id,name']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('When')->dateTime('d M H:i', config('campe.display_timezone')),
                TextColumn::make('action')->searchable()->badge()->color('gray'),
                TextColumn::make('user.name')->label('By')->placeholder('System'),
                TextColumn::make('branch.name')->label('Branch')->placeholder('—'),
                TextColumn::make('auditable_type')->label('Subject')->formatStateUsing(fn ($state, AuditLog $r) => $state ? "{$state} #{$r->auditable_id}" : '—'),
            ])
            ->filters([
                SelectFilter::make('branch_id')->label('Branch')->options(fn () => Branch::query()->orderBy('name')->pluck('name', 'id')),
                SelectFilter::make('action')->options(fn () => AuditLog::query()->distinct()->orderBy('action')->pluck('action', 'action')),
            ])
            ->recordActions([ViewAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ListAuditLogs::route('/')];
    }
}
