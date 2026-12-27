<?php

namespace App\Filament\Resources;

use App\Domains\Jobs\Models\Location;
use App\Filament\Resources\LocationResource\Pages;
use App\Filament\Support\Admin;
use App\Filament\Support\SeoAction;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Towns and cities jobs are filed under (/{hub}/location/{slug}). */
class LocationResource extends Resource
{
    protected static ?string $model = Location::class;

    protected static ?string $navigationGroup = 'Jobs';

    protected static ?string $navigationIcon = 'heroicon-o-map-pin';

    protected static ?int $navigationSort = 4;

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Location')
                ->columns(2)
                ->schema([
                    Forms\Components\TextInput::make('name')->required()->maxLength(255),
                    Admin::slug('name', Location::class),
                    Forms\Components\TextInput::make('province')->maxLength(255),
                    Forms\Components\TextInput::make('country')->maxLength(255)->default('Zimbabwe'),
                    Forms\Components\TextInput::make('position')
                        ->label('Order')
                        ->numeric()
                        ->default(0)
                        ->required()
                        ->helperText('Lower numbers are listed first.'),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->withCount('jobs'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('name')->searchable()->sortable()->weight('medium'),
                Tables\Columns\TextColumn::make('province')->searchable()->placeholder('Not set'),
                Tables\Columns\TextColumn::make('country')->sortable(),
                Tables\Columns\TextColumn::make('jobs_count')->label('Jobs')->sortable()->alignEnd(),
                Tables\Columns\TextColumn::make('position')->label('Order')->sortable(),
                Tables\Columns\TextColumn::make('created_at')->label('Added')->since()->sortable(),
                Tables\Columns\TextColumn::make('slug')->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('updated_at')->label('Updated')->dateTime('j M Y H:i')->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('country')
                    ->options(fn (): array => Location::query()->whereNotNull('country')->distinct()->orderBy('country')->pluck('country', 'country')->all()),
                Tables\Filters\TernaryFilter::make('has_jobs')
                    ->label('Has jobs')
                    ->queries(
                        true: fn (Builder $query) => $query->has('jobs'),
                        false: fn (Builder $query) => $query->doesntHave('jobs'),
                    ),
            ])
            ->actions([
                Admin::viewOnSite(fn (Location $record): string => url(app(\App\Domains\Web\Support\SiteData::class)->locationUrl($record))),
                SeoAction::make(fn (Location $record, string $hub): string => "/{$hub}/location/{$record->slug}", perHub: true),
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make()
                    ->modalDescription('The location page is removed. Its jobs stay on the site and keep their location text.'),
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
            'index' => Pages\ListLocations::route('/'),
            'create' => Pages\CreateLocation::route('/create'),
            'edit' => Pages\EditLocation::route('/{record}/edit'),
        ];
    }
}
