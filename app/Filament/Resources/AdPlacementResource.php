<?php

namespace App\Filament\Resources;

use App\Domains\Monetization\Enums\AdType;
use App\Domains\Monetization\Models\AdPlacement;
use App\Filament\Resources\AdPlacementResource\Pages;
use App\Filament\Support\Admin;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

/**
 * Ad inventory served by the ads API (/api/ads): AdSense units, banners and
 * house ads per slot. The website's own AdSense units are set under
 * Settings > Advertising.
 */
class AdPlacementResource extends Resource
{
    protected static ?string $model = AdPlacement::class;

    protected static ?string $navigationGroup = 'Sales';

    protected static ?string $navigationIcon = 'heroicon-o-megaphone';

    protected static ?string $navigationLabel = 'Ad placements';

    protected static ?int $navigationSort = 5;

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Placement')
                ->description('These feed the ads API used by apps and widgets. The AdSense units shown on the website pages are set in Settings > Advertising, and the affiliate banners in Settings > Partner promotions.')
                ->columns(2)
                ->schema([
                    Forms\Components\TextInput::make('slot')
                        ->required()
                        ->maxLength(64)
                        ->placeholder('home_top')
                        ->helperText('The position name the page asks for, for example home_top or job_sidebar.'),
                    Forms\Components\Select::make('type')
                        ->options(['adsense' => 'AdSense unit', 'banner' => 'Banner image', 'house' => 'House ad'])
                        ->default(AdType::AdSense->value)
                        ->required()
                        ->live()
                        ->selectablePlaceholder(false),
                    Forms\Components\Select::make('hub')->options(Admin::hubs())->placeholder('All hubs'),
                    Forms\Components\TextInput::make('position')->label('Order')->numeric()->default(0)->required()->helperText('Lower numbers are served first.'),
                    Forms\Components\Toggle::make('is_active')->label('Active')->default(true)->columnSpanFull(),
                ]),

            Forms\Components\Section::make('AdSense')
                ->columns(2)
                ->visible(fn (Forms\Get $get): bool => $get('type') === AdType::AdSense->value)
                ->schema([
                    Forms\Components\TextInput::make('adsense_client')->label('Publisher id')->maxLength(255)->placeholder('ca-pub-0000000000000000'),
                    Forms\Components\TextInput::make('adsense_slot')->label('Ad unit id')->maxLength(255),
                ]),

            Forms\Components\Section::make('Banner')
                ->columns(2)
                ->visible(fn (Forms\Get $get): bool => $get('type') !== AdType::AdSense->value)
                ->schema([
                    Forms\Components\TextInput::make('image_path')->label('Image link or path')->maxLength(255)->columnSpanFull(),
                    Forms\Components\TextInput::make('target_url')->label('Click-through link')->url()->maxLength(255),
                    Forms\Components\TextInput::make('alt_text')->label('Image description')->maxLength(255),
                ]),

            Forms\Components\Section::make('Schedule')
                ->columns(2)
                ->description('Optional. Blank means always on while active.')
                ->schema([
                    Forms\Components\DateTimePicker::make('starts_at')->seconds(false),
                    Forms\Components\DateTimePicker::make('ends_at')->seconds(false)->after('starts_at'),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('slot')->searchable()->sortable()->weight('medium'),
                Tables\Columns\TextColumn::make('type')->formatStateUsing(fn ($state) => Admin::label($state))->badge()->color('gray'),
                Admin::hubColumn(),
                Tables\Columns\IconColumn::make('is_active')->label('Active')->boolean()->sortable(),
                Tables\Columns\TextColumn::make('position')->label('Order')->sortable(),
                Tables\Columns\TextColumn::make('ends_at')->label('Ends')->date('j M Y')->placeholder('No end')->sortable(),
                Tables\Columns\TextColumn::make('starts_at')->label('Starts')->date('j M Y')->placeholder('Now')->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('adsense_slot')->label('Ad unit')->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('target_url')->label('Link')->limit(40)->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('created_at')->label('Added')->dateTime('j M Y H:i')->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('type')->options(Admin::enum(AdType::class)),
                Tables\Filters\SelectFilter::make('hub')->options(Admin::hubs()),
                Tables\Filters\TernaryFilter::make('is_active')->label('Active'),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListAdPlacements::route('/'),
            'create' => Pages\CreateAdPlacement::route('/create'),
            'edit' => Pages\EditAdPlacement::route('/{record}/edit'),
        ];
    }
}
