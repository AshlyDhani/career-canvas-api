<?php

namespace App\Filament\Resources;

use App\Domains\Admin\Services\PaymentReview;
use App\Domains\Monetization\Enums\PaymentMethod;
use App\Domains\Monetization\Enums\PaymentPurpose;
use App\Domains\Monetization\Enums\PaymentStatus;
use App\Domains\Monetization\Models\Payment;
use App\Filament\Resources\PaymentResource\Pages;
use App\Filament\Support\Admin;
use Filament\Forms;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Manual payments (bank transfer, mobile money, cash) employers report for
 * credits, placements and other paid extras. A financial record: never typed
 * in, edited or deleted here. An admin confirms a pending payment once the
 * money is seen (which delivers what was bought) or rejects it.
 */
class PaymentResource extends Resource
{
    protected static ?string $model = Payment::class;

    protected static ?string $navigationGroup = 'Sales';

    protected static ?string $navigationIcon = 'heroicon-o-banknotes';

    protected static ?int $navigationSort = 2;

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

    public static function getNavigationBadge(): ?string
    {
        $pending = Payment::pending()->count();

        return $pending > 0 ? (string) $pending : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Awaiting confirmation';
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Infolists\Components\Section::make('Payment')
                ->columns(3)
                ->schema([
                    Infolists\Components\TextEntry::make('user.email')->label('Paid by'),
                    Infolists\Components\TextEntry::make('purpose')->formatStateUsing(fn ($state) => Admin::label($state)),
                    Infolists\Components\TextEntry::make('status')->badge()
                        ->formatStateUsing(fn ($state) => Admin::label($state))
                        ->color(fn ($state) => Admin::statusColor($state)),
                    Infolists\Components\TextEntry::make('amount')
                        ->formatStateUsing(fn ($state, Payment $record) => $record->currency.' '.number_format($state / 100, 2)),
                    Infolists\Components\TextEntry::make('method')->formatStateUsing(fn ($state) => Admin::label($state)),
                    Infolists\Components\TextEntry::make('reference')->placeholder('None')->copyable(),
                    Infolists\Components\TextEntry::make('created_at')->label('Reported')->dateTime('j M Y H:i'),
                    Infolists\Components\TextEntry::make('confirmed_at')->label('Decided')->dateTime('j M Y H:i')->placeholder('Not yet'),
                    Infolists\Components\TextEntry::make('confirmedBy.email')->label('Decided by')->placeholder('Nobody yet'),
                    Infolists\Components\TextEntry::make('admin_note')->label('Admin note')->placeholder('None')->columnSpanFull(),
                ]),
            Infolists\Components\Section::make('Details from checkout')
                ->collapsed()
                ->visible(fn (Payment $record): bool => filled($record->metadata))
                ->schema([
                    Infolists\Components\TextEntry::make('metadata')
                        ->hiddenLabel()
                        ->formatStateUsing(fn (Payment $record): string => json_encode($record->metadata, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES))
                        ->fontFamily('mono'),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('user'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('user.email')->label('Paid by')->searchable()->weight('medium'),
                Tables\Columns\TextColumn::make('purpose')->formatStateUsing(fn ($state) => Admin::label($state))->badge()->color('gray'),
                Admin::moneyColumn(),
                Tables\Columns\TextColumn::make('method')->formatStateUsing(fn ($state) => Admin::label($state)),
                Tables\Columns\TextColumn::make('reference')->searchable()->placeholder('None')->copyable(),
                Admin::statusColumn(),
                Tables\Columns\TextColumn::make('created_at')->label('Reported')->since()->sortable()
                    ->tooltip(fn (Payment $record): ?string => $record->created_at?->format('j M Y H:i')),
                Tables\Columns\TextColumn::make('confirmed_at')->label('Decided')->dateTime('j M Y H:i')->sortable()->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('admin_note')->limit(40)->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')->options(Admin::enum(PaymentStatus::class)),
                Tables\Filters\SelectFilter::make('purpose')->options(Admin::enum(PaymentPurpose::class)),
                Tables\Filters\SelectFilter::make('method')->options(Admin::enum(PaymentMethod::class)),
                Admin::dateFilter('created_at', 'Reported'),
            ])
            ->actions([
                Tables\Actions\Action::make('confirm')
                    ->label('Confirm')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->modalHeading('Confirm payment received')
                    ->modalDescription('Confirming delivers what was bought (credits, placement, access) straight away and cannot be undone.')
                    ->form([Forms\Components\Textarea::make('admin_note')->label('Note (optional)')->rows(2)->maxLength(1000)])
                    ->visible(fn (Payment $record): bool => $record->isPending())
                    ->action(function (Payment $record, array $data): void {
                        app(PaymentReview::class)->confirm(auth()->user(), $record, $data['admin_note'] ?? null)
                            ? Notification::make()->title('Payment confirmed')->success()->send()
                            : Notification::make()->title('Only a pending payment can be confirmed')->warning()->send();
                    }),
                Tables\Actions\Action::make('reject')
                    ->label('Reject')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->modalHeading('Reject payment')
                    ->modalDescription('Nothing is delivered. This cannot be undone.')
                    ->form([Forms\Components\Textarea::make('admin_note')->label('Reason (optional)')->rows(2)->maxLength(1000)])
                    ->visible(fn (Payment $record): bool => $record->isPending())
                    ->action(function (Payment $record, array $data): void {
                        app(PaymentReview::class)->reject(auth()->user(), $record, $data['admin_note'] ?? null)
                            ? Notification::make()->title('Payment rejected')->success()->send()
                            : Notification::make()->title('Only a pending payment can be rejected')->warning()->send();
                    }),
                Tables\Actions\ViewAction::make(),
            ])
            ->bulkActions([]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPayments::route('/'),
        ];
    }
}
