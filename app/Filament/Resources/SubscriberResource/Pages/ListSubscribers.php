<?php

namespace App\Filament\Resources\SubscriberResource\Pages;

use App\Domains\Admin\Services\AdminAudit;
use App\Domains\Admin\Services\SubscriberExport;
use App\Domains\Admin\Services\SubscriberImport;
use App\Domains\Jobs\Models\Location;
use App\Domains\Shared\Models\Subscriber;
use App\Filament\Resources\SubscriberResource;
use App\Filament\Resources\SubscriberResource\Widgets\SubscriberStats;
use App\Filament\Support\Admin;
use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Components\Tab;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListSubscribers extends ListRecords
{
    protected static string $resource = SubscriberResource::class;

    protected function getHeaderWidgets(): array
    {
        return [SubscriberStats::class];
    }

    public function getTabs(): array
    {
        $active = fn (string $channel): int => Subscriber::query()->where('channel', $channel)->where('is_active', true)->count();

        return [
            'all' => Tab::make('All'),
            'email' => Tab::make('Email')
                ->icon('heroicon-m-envelope')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('channel', Subscriber::EMAIL)->where('is_active', true))
                ->badge($active(Subscriber::EMAIL) ?: null),
            'whatsapp' => Tab::make('WhatsApp')
                ->icon('heroicon-m-chat-bubble-left-ellipsis')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('channel', Subscriber::WHATSAPP)->where('is_active', true))
                ->badge($active(Subscriber::WHATSAPP) ?: null)
                ->badgeColor('success'),
            'unsubscribed' => Tab::make('Unsubscribed')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('is_active', false)),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            // A plain streamed CSV (not Filament's export feature, which needs
            // the zip extension and a queue). It follows the tab and filters.
            Actions\Action::make('download_csv')
                ->label('Download CSV')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->action(fn () => app(SubscriberExport::class)->download($this->getFilteredTableQuery())),
            Actions\Action::make('import')
                ->label('Import a list')
                ->icon('heroicon-o-arrow-up-tray')
                ->color('gray')
                ->modalHeading('Import a list of subscribers')
                ->modalDescription('Paste email addresses or WhatsApp numbers. Anyone already on the list is left as they are, and people who unsubscribed are never switched back on.')
                ->modalSubmitActionLabel('Import')
                ->form([
                    Forms\Components\Radio::make('channel')
                        ->label('These are')
                        ->options(['email' => 'Email addresses', 'whatsapp' => 'WhatsApp numbers'])
                        ->default(Subscriber::EMAIL)
                        ->inline()
                        ->required(),
                    Forms\Components\Textarea::make('contacts')
                        ->label('The list')
                        ->rows(8)
                        ->required()
                        ->placeholder("rudo@example.com\ntendai@example.com")
                        ->helperText('One per line, or separated by commas. A column copied from a spreadsheet works. Local numbers such as 0771234567 are saved as +263771234567. Up to '.number_format(SubscriberImport::LIMIT).' at a time.'),
                    Forms\Components\Grid::make(2)->schema([
                        Forms\Components\Select::make('frequency')
                            ->label('Send them alerts')
                            ->options(['weekly' => 'Once a week', 'daily' => 'Daily'])
                            ->default(Subscriber::WEEKLY)
                            ->selectablePlaceholder(false)
                            ->required(),
                        Forms\Components\Select::make('hubs')->label('Job types')->multiple()->options(Admin::hubs())->placeholder('Everything'),
                        Forms\Components\Select::make('categories')->multiple()->searchable()->options(fn (): array => SubscriberResource::categories())->placeholder('Every category'),
                        Forms\Components\Select::make('locations')->label('Cities')->multiple()->searchable()
                            ->options(fn (): array => Location::query()->orderBy('name')->pluck('name', 'slug')->all())->placeholder('Anywhere'),
                    ]),
                    Forms\Components\Checkbox::make('consent')
                        ->label('These people asked to receive job alerts from us')
                        ->helperText('Sending to people who did not ask gets the sending address marked as spam, and then real subscribers stop receiving their alerts too.')
                        ->accepted()
                        ->validationMessages(['accepted' => 'Only import people who asked for job alerts.']),
                ])
                ->action(function (array $data): void {
                    $result = app(SubscriberImport::class)->import((string) $data['contacts'], (string) $data['channel'], $data);

                    app(AdminAudit::class)->record(auth()->user(), 'import_subscribers', metadata: [
                        'channel' => $data['channel'],
                        'added' => $result['added'],
                        'existing' => $result['existing'],
                        'unsubscribed' => $result['unsubscribed'],
                        'invalid' => count($result['invalid']),
                    ]);

                    $lines = array_filter([
                        $result['added'].' added.',
                        $result['existing'] > 0 ? $result['existing'].' already on the list.' : null,
                        $result['unsubscribed'] > 0 ? $result['unsubscribed'].' had unsubscribed and were left off.' : null,
                        $result['invalid'] !== [] ? count($result['invalid']).' not valid: '.implode(', ', array_slice($result['invalid'], 0, 5)).(count($result['invalid']) > 5 ? ' and more.' : '.') : null,
                    ]);

                    Notification::make()
                        ->title($result['added'] > 0 ? 'List imported' : 'Nobody new was added')
                        ->body(implode(' ', $lines))
                        ->{$result['added'] > 0 ? 'success' : 'warning'}()
                        ->persistent()
                        ->send();
                }),
            Actions\CreateAction::make()->label('Add subscriber'),
        ];
    }
}
