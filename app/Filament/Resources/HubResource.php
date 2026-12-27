<?php

namespace App\Filament\Resources;

use App\Domains\Jobs\Models\Hub;
use App\Filament\Resources\HubResource\Pages;
use App\Filament\Support\Admin;
use App\Filament\Support\SeoAction;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The three hubs (Zimbabwe, cruise ship, remote). Their addresses are wired
 * into the routes, and deleting one would delete every job in it, so hubs can
 * be edited but not added or removed.
 */
class HubResource extends Resource
{
    protected static ?string $model = Hub::class;

    protected static ?string $navigationGroup = 'Jobs';

    protected static ?string $navigationIcon = 'heroicon-o-globe-alt';

    protected static ?int $navigationSort = 5;

    protected static ?string $recordTitleAttribute = 'name';

    public static function canCreate(): bool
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

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Hub')
                ->description('The three hubs are fixed: their addresses are part of the site structure, so they cannot be added, removed or re-addressed here.')
                ->columns(2)
                ->schema([
                    Forms\Components\TextInput::make('name')->required()->maxLength(255),
                    Forms\Components\TextInput::make('slug')->disabled()->dehydrated(false),
                    Forms\Components\TextInput::make('tagline')->maxLength(255)->columnSpanFull(),
                    Forms\Components\Textarea::make('description')->rows(4)->columnSpanFull(),
                    Forms\Components\TextInput::make('position')->label('Order')->numeric()->required()->default(0),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->withCount('jobs'))
            ->defaultSort('position')
            ->paginated(false)
            ->columns([
                Tables\Columns\TextColumn::make('position')->label('#')->sortable(),
                Tables\Columns\TextColumn::make('name')->weight('medium')->searchable(),
                Tables\Columns\TextColumn::make('tagline')->limit(70)->color('gray'),
                Tables\Columns\TextColumn::make('jobs_count')->label('Jobs')->alignEnd(),
                Tables\Columns\TextColumn::make('slug')->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('updated_at')->label('Updated')->dateTime('j M Y H:i')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->actions([
                Admin::viewOnSite(fn (Hub $record): string => url('/'.$record->slug)),
                SeoAction::make(fn (Hub $record): string => '/'.$record->slug),
                Tables\Actions\EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListHubs::route('/'),
            'edit' => Pages\EditHub::route('/{record}/edit'),
        ];
    }
}
