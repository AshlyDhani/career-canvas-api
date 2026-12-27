<?php

namespace App\Filament\Resources;

use App\Domains\Admin\Models\Promotion;
use App\Domains\Admin\Services\AdPositions;
use App\Domains\Advertising\Models\AdPackage;
use App\Filament\Resources\AdPackageResource\Pages;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * What a business can book on /advertise, and what each length of run costs.
 * The page and the checkout both read from here, so a price changed here is
 * the price charged from the next booking on. Bookings already made keep the
 * price they were made at.
 */
class AdPackageResource extends Resource
{
    protected static ?string $model = AdPackage::class;

    protected static ?string $slug = 'advert-packages';

    protected static ?string $navigationGroup = 'Sales';

    protected static ?string $navigationIcon = 'heroicon-o-tag';

    protected static ?string $navigationLabel = 'Advert packages';

    protected static ?string $modelLabel = 'advert package';

    protected static ?int $navigationSort = 4;

    protected static ?string $recordTitleAttribute = 'name';

    /** What the client supplies => how it is described here. */
    private const KINDS = [
        Promotion::KIND_IMAGE => 'Banner image (the client uploads artwork)',
        Promotion::KIND_CARD => 'Card (logo, headline, text and button: no artwork needed)',
    ];

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Package')
                ->columns(2)
                ->schema([
                    Forms\Components\TextInput::make('name')->required()->maxLength(80),
                    Forms\Components\TextInput::make('tagline')->maxLength(120)->helperText('One short line under the name on the price card.'),
                    Forms\Components\Textarea::make('description')
                        ->rows(3)
                        ->maxLength(600)
                        ->helperText('Where the advert shows, in plain words. Clients read this before they book.')
                        ->columnSpanFull(),
                    Forms\Components\Repeater::make('features')
                        ->simple(Forms\Components\TextInput::make('feature')->required()->maxLength(120))
                        ->addActionLabel('Add a point')
                        ->reorderable()
                        ->defaultItems(0)
                        ->helperText('The ticked points on the price card.')
                        ->columnSpanFull(),
                ]),

            Forms\Components\Section::make('Where it shows')
                ->description('A booking of this package becomes a booked partner promotion with these settings. Changing them here affects new bookings only.')
                ->columns(2)
                ->schema([
                    Forms\Components\Select::make('kind')
                        ->label('What the client supplies')
                        ->options(self::KINDS)
                        ->required()
                        ->native(false)
                        ->default(Promotion::KIND_IMAGE),
                    Forms\Components\Select::make('shape')
                        ->label('Kind of position')
                        ->options(AdPositions::SHAPES)
                        ->required()
                        ->native(false)
                        ->live()
                        ->afterStateUpdated(fn (Forms\Set $set) => $set('positions', []))
                        ->helperText('Wide banner: 728 x 90 on computers and 300 x 250 on phones. Sidebar box: 300 x 250. In-feed: between the job cards.'),
                    Forms\Components\Select::make('positions')
                        ->label('Only these positions')
                        ->multiple()
                        ->options(fn (Get $get): array => collect(AdPositions::POSITIONS)
                            ->filter(fn (array $position): bool => $position[2] === $get('shape'))
                            ->map(fn (array $position): string => $position[0].': '.$position[1])
                            ->all())
                        ->helperText('Leave empty for every position of that kind across the site, which is what most packages want.')
                        ->columnSpanFull(),
                ]),

            Forms\Components\Section::make('Prices')
                ->description('One row for each length of run you sell. The page shows them shortest first and works out the saving against the shortest run.')
                ->schema([
                    Forms\Components\Repeater::make('price_list')
                        ->hiddenLabel()
                        ->columns(2)
                        ->minItems(1)
                        ->defaultItems(1)
                        ->addActionLabel('Add a length of run')
                        ->reorderable(false)
                        ->schema([
                            Forms\Components\TextInput::make('days')->label('Days')->required()->integer()->minValue(1)->maxValue(365)->distinct(),
                            Forms\Components\TextInput::make('price')->label('Price')->required()->numeric()->minValue(1)->prefix('USD'),
                        ]),
                ]),

            Forms\Components\Section::make('Selling')
                ->columns(2)
                ->schema([
                    Forms\Components\TextInput::make('slots')
                        ->label('Places')
                        ->integer()
                        ->minValue(1)
                        ->helperText('How many clients may run this package at the same time. When they are all taken the page says "Fully booked". Leave empty for no limit.'),
                    Forms\Components\TextInput::make('position')->label('Order on the page')->integer()->minValue(0)->default(0)->helperText('Lowest first.'),
                    Forms\Components\Toggle::make('is_active')->label('On sale')->default(true)->helperText('Off takes it off the Advertise page. Bookings already made are not affected.'),
                    Forms\Components\Toggle::make('is_popular')->label('Mark as most popular')->helperText('Highlights its price card.'),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('position')
            ->reorderable('position')
            ->columns([
                Tables\Columns\TextColumn::make('name')->weight('medium')->searchable()
                    ->description(fn (AdPackage $record): ?string => $record->tagline),
                Tables\Columns\TextColumn::make('shape')->label('Position')->badge()->color('gray')
                    ->formatStateUsing(fn (string $state): string => AdPositions::SHAPES[$state] ?? $state),
                Tables\Columns\TextColumn::make('prices')
                    ->label('Prices')
                    ->getStateUsing(fn (AdPackage $record): string => collect($record->durations())
                        ->map(fn (int $cents, int $days): string => $days.' days $'.number_format($cents / 100, $cents % 100 === 0 ? 0 : 2))
                        ->implode('   ')),
                Tables\Columns\TextColumn::make('places')
                    ->label('Places taken')
                    ->getStateUsing(fn (AdPackage $record): string => $record->taken().($record->slots !== null ? ' of '.$record->slots : ''))
                    ->color(fn (AdPackage $record): string => $record->isFull() ? 'danger' : 'gray'),
                Tables\Columns\IconColumn::make('is_popular')->label('Popular')->boolean()->toggleable(),
                Tables\Columns\ToggleColumn::make('is_active')->label('On sale'),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make()
                    ->modalDescription('Takes the package off the Advertise page for good. Bookings already made keep running. To stop selling it for a while, switch "On sale" off instead.'),
            ])
            ->bulkActions([]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListAdPackages::route('/'),
            'create' => Pages\CreateAdPackage::route('/create'),
            'edit' => Pages\EditAdPackage::route('/{record}/edit'),
        ];
    }

    /**
     * The model's `prices` (days => cents) as the rows the form edits.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function forForm(array $data): array
    {
        $prices = is_string($data['prices'] ?? null) ? (array) json_decode($data['prices'], true) : (array) ($data['prices'] ?? []);
        ksort($prices);

        $data['price_list'] = collect($prices)
            ->map(fn ($cents, $days): array => ['days' => (int) $days, 'price' => ((int) $cents) / 100])
            ->values()->all();

        return $data;
    }

    /**
     * And back: the rows as `prices`, with a code made from the name for a
     * new package.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function fromForm(array $data, ?Model $record = null): array
    {
        $prices = [];

        foreach ((array) ($data['price_list'] ?? []) as $row) {
            if ((int) ($row['days'] ?? 0) > 0 && (float) ($row['price'] ?? 0) > 0) {
                $prices[(int) $row['days']] = (int) round(((float) $row['price']) * 100);
            }
        }

        ksort($prices);
        unset($data['price_list']);

        $data['prices'] = $prices;
        $data['positions'] = array_values(array_filter((array) ($data['positions'] ?? [])));
        $data['features'] = array_values(array_filter((array) ($data['features'] ?? [])));

        if ($record === null) {
            $base = Str::slug((string) ($data['name'] ?? '')) ?: 'package';
            $code = $base;
            for ($n = 2; AdPackage::where('code', $code)->exists(); $n++) {
                $code = $base.'-'.$n;
            }
            $data['code'] = Str::limit($code, 40, '');
        }

        return $data;
    }
}
