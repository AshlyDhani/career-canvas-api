<?php

namespace App\Filament\Resources;

use App\Domains\Employer\Models\JobPost;
use App\Domains\Monetization\Models\JobBoost;
use App\Filament\Resources\JobBoostResource\Pages;
use App\Filament\Support\Admin;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Paynow purchases of a featured or sponsored boost for a job post. Created at
 * checkout and settled by Paynow: a payment history, so view only.
 */
class JobBoostResource extends Resource
{
    protected static ?string $model = JobBoost::class;

    protected static ?string $navigationGroup = 'Sales';

    protected static ?string $navigationIcon = 'heroicon-o-rocket-launch';

    protected static ?string $navigationLabel = 'Job boosts';

    protected static ?int $navigationSort = 4;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function postTitle(JobBoost $boost): string
    {
        return JobPost::withTrashed()->whereKey($boost->job_post_id)->value('title') ?? 'Deleted post #'.$boost->job_post_id;
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Infolists\Components\Section::make('Boost')
                ->columns(3)
                ->schema([
                    Infolists\Components\TextEntry::make('id')->label('Order')->formatStateUsing(fn ($state) => 'BOOST-'.$state),
                    Infolists\Components\TextEntry::make('tier')->formatStateUsing(fn ($state) => Admin::label($state)),
                    Infolists\Components\TextEntry::make('status')->badge()
                        ->formatStateUsing(fn ($state) => Admin::label($state))
                        ->color(fn ($state) => Admin::statusColor($state)),
                    Infolists\Components\TextEntry::make('job_post_id')->label('Job post')->formatStateUsing(fn (JobBoost $record) => self::postTitle($record))->columnSpan(2),
                    Infolists\Components\TextEntry::make('user.email')->label('Bought by'),
                    Infolists\Components\TextEntry::make('amount')
                        ->formatStateUsing(fn ($state, JobBoost $record) => $record->currency.' '.number_format($state / 100, 2)),
                    Infolists\Components\TextEntry::make('payment_method')->label('Paid with')->formatStateUsing(fn ($state) => Admin::label($state)),
                    Infolists\Components\TextEntry::make('paynow_reference')->label('Paynow reference')->placeholder('None')->copyable(),
                    Infolists\Components\TextEntry::make('created_at')->label('Ordered')->dateTime('j M Y H:i'),
                    Infolists\Components\TextEntry::make('paid_at')->label('Paid')->dateTime('j M Y H:i')->placeholder('Not paid'),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('user'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('id')->label('Order')->formatStateUsing(fn ($state) => 'BOOST-'.$state)->sortable(),
                Tables\Columns\TextColumn::make('job_post_id')
                    ->label('Job post')
                    ->formatStateUsing(fn (JobBoost $record) => self::postTitle($record))
                    ->limit(50)
                    ->weight('medium')
                    ->description(fn (JobBoost $record): ?string => $record->user?->email),
                Tables\Columns\TextColumn::make('tier')->formatStateUsing(fn ($state) => Admin::label($state))->badge()->color('gray'),
                Admin::moneyColumn(),
                Admin::statusColumn(),
                Tables\Columns\TextColumn::make('created_at')->label('Ordered')->since()->sortable(),
                Tables\Columns\TextColumn::make('paid_at')->label('Paid')->dateTime('j M Y H:i')->placeholder('Not paid')->sortable()->toggleable(),
                Tables\Columns\TextColumn::make('user.email')->label('Bought by')->searchable()->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('payment_method')->label('Paid with')->formatStateUsing(fn ($state) => Admin::label($state))->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('paynow_reference')->label('Paynow ref')->searchable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->options([JobBoost::PENDING => 'Pending', JobBoost::PAID => 'Paid', JobBoost::FAILED => 'Failed']),
                Tables\Filters\SelectFilter::make('tier')->options(['featured' => 'Featured', 'sponsored' => 'Sponsored']),
                Admin::dateFilter('created_at', 'Ordered'),
            ])
            ->actions([
                Tables\Actions\ViewAction::make(),
            ])
            ->bulkActions([]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListJobBoosts::route('/'),
        ];
    }
}
