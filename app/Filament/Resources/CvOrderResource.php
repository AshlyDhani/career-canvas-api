<?php

namespace App\Filament\Resources;

use App\Domains\Admin\Services\CvOrderReview;
use App\Domains\Monetization\Models\CvOrder;
use App\Filament\Resources\CvOrderResource\Pages;
use App\Filament\Support\Admin;
use Filament\Forms;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Paid CV writing orders. An order is created by the customer at checkout and
 * settled by Paynow, so it is not typed in or edited here. An admin can settle
 * a pending order by hand, re-check it with Paynow, or delete a dead one.
 */
class CvOrderResource extends Resource
{
    protected static ?string $model = CvOrder::class;

    protected static ?string $navigationGroup = 'Sales';

    protected static ?string $navigationIcon = 'heroicon-o-document-check';

    protected static ?string $navigationLabel = 'CV orders';

    protected static ?string $modelLabel = 'CV order';

    protected static ?int $navigationSort = 1;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $paid = CvOrder::where('status', CvOrder::PAID)->where('paid_at', '>=', now()->subDays(7))->count();

        return $paid > 0 ? (string) $paid : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Paid in the last 7 days';
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Infolists\Components\Section::make('Order')
                ->columns(3)
                ->schema([
                    Infolists\Components\TextEntry::make('id')->label('Order')->formatStateUsing(fn ($state) => 'CV-'.$state),
                    Infolists\Components\TextEntry::make('package')->formatStateUsing(fn ($state) => Admin::label($state)),
                    Infolists\Components\TextEntry::make('status')->badge()
                        ->formatStateUsing(fn ($state) => Admin::label($state))
                        ->color(fn ($state) => Admin::statusColor($state)),
                    Infolists\Components\TextEntry::make('amount')
                        ->formatStateUsing(fn ($state, CvOrder $record) => $record->currency.' '.number_format($state / 100, 2)),
                    Infolists\Components\TextEntry::make('payment_method')->label('Paid with')->formatStateUsing(fn ($state) => Admin::label($state)),
                    Infolists\Components\TextEntry::make('paynow_reference')->label('Paynow reference')->placeholder('None')->copyable(),
                    Infolists\Components\TextEntry::make('created_at')->label('Ordered')->dateTime('j M Y H:i'),
                    Infolists\Components\TextEntry::make('paid_at')->label('Paid')->dateTime('j M Y H:i')->placeholder('Not paid'),
                ]),
            Infolists\Components\Section::make('Customer')
                ->columns(3)
                ->schema([
                    Infolists\Components\TextEntry::make('name'),
                    Infolists\Components\TextEntry::make('email')->copyable(),
                    Infolists\Components\TextEntry::make('phone')->placeholder('Not given')->copyable(),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('id')->label('Order')->formatStateUsing(fn ($state) => 'CV-'.$state)->sortable(),
                Tables\Columns\TextColumn::make('name')
                    ->label('Customer')
                    ->searchable()
                    ->weight('medium')
                    ->description(fn (CvOrder $record): string => $record->email),
                Tables\Columns\TextColumn::make('package')->formatStateUsing(fn ($state) => Admin::label($state))->badge()->color('gray'),
                Admin::moneyColumn(),
                Admin::statusColumn(),
                Tables\Columns\TextColumn::make('created_at')->label('Ordered')->since()->sortable()
                    ->tooltip(fn (CvOrder $record): ?string => $record->created_at?->format('j M Y H:i')),
                Tables\Columns\TextColumn::make('paid_at')->label('Paid')->dateTime('j M Y H:i')->sortable()->placeholder('Not paid')->toggleable(),
                Tables\Columns\TextColumn::make('email')->searchable()->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('phone')->searchable()->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('payment_method')->label('Paid with')->formatStateUsing(fn ($state) => Admin::label($state))->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('paynow_reference')->label('Paynow ref')->searchable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->options([CvOrder::PENDING => 'Pending', CvOrder::PAID => 'Paid', CvOrder::FAILED => 'Failed']),
                Tables\Filters\SelectFilter::make('package')
                    ->options(fn (): array => collect(array_keys((array) config('monetization.cv_packages')))->mapWithKeys(fn ($key) => [$key => Admin::label($key)])->all()),
                Admin::dateFilter('created_at', 'Ordered'),
            ])
            ->actions([
                Tables\Actions\ViewAction::make(),
                Tables\Actions\ActionGroup::make([
                    Tables\Actions\Action::make('recheck')
                        ->label('Check with Paynow')
                        ->icon('heroicon-o-arrow-path')
                        ->visible(fn (CvOrder $record): bool => $record->status === CvOrder::PENDING && filled($record->paynow_poll_url))
                        ->action(function (CvOrder $record): void {
                            $order = app(CvOrderReview::class)->recheck($record);
                            Notification::make()->title('Paynow says: '.Admin::label($order->status))->info()->send();
                        }),
                    Tables\Actions\Action::make('mark_paid')
                        ->label('Mark as paid')
                        ->icon('heroicon-o-banknotes')
                        ->color('success')
                        ->modalHeading('Mark this order as paid')
                        ->modalDescription('Use this only when you have seen the money. The customer is emailed a payment confirmation and the order cannot go back to pending.')
                        ->form([
                            Forms\Components\TextInput::make('reference')->label('Payment reference (optional)')->maxLength(255),
                        ])
                        ->visible(fn (CvOrder $record): bool => $record->status === CvOrder::PENDING)
                        ->action(function (CvOrder $record, array $data): void {
                            $done = app(CvOrderReview::class)->markPaid(auth()->user(), $record, $data['reference'] ?? null);
                            $done
                                ? Notification::make()->title('Order marked as paid')->success()->send()
                                : Notification::make()->title('Order was already settled')->warning()->send();
                        }),
                    Tables\Actions\Action::make('mark_failed')
                        ->label('Mark as failed')
                        ->icon('heroicon-o-x-circle')
                        ->color('danger')
                        ->requiresConfirmation()
                        ->modalDescription('The customer did not pay. The order is closed and cannot go back to pending.')
                        ->visible(fn (CvOrder $record): bool => $record->status === CvOrder::PENDING)
                        ->action(function (CvOrder $record): void {
                            $done = app(CvOrderReview::class)->markFailed(auth()->user(), $record);
                            $done
                                ? Notification::make()->title('Order marked as failed')->success()->send()
                                : Notification::make()->title('Order was already settled')->warning()->send();
                        }),
                    Tables\Actions\DeleteAction::make()
                        ->visible(fn (CvOrder $record): bool => $record->status !== CvOrder::PAID)
                        ->modalDescription('Removes this unpaid order. Paid orders are kept as a sales record.'),
                ]),
            ])
            ->bulkActions([]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCvOrders::route('/'),
        ];
    }
}
