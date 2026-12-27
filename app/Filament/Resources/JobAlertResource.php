<?php

namespace App\Filament\Resources;

use App\Domains\Candidate\Enums\AlertFrequency;
use App\Domains\Candidate\Models\JobAlert;
use App\Filament\Resources\JobAlertResource\Pages;
use App\Filament\Support\Admin;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Saved searches signed-in candidates get emailed about. */
class JobAlertResource extends Resource
{
    protected static ?string $model = JobAlert::class;

    protected static ?string $navigationGroup = 'Candidates';

    protected static ?string $navigationIcon = 'heroicon-o-bell-alert';

    protected static ?int $navigationSort = 3;

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Alert')
                ->columns(2)
                ->schema([
                    Forms\Components\Select::make('user_id')
                        ->label('Account')
                        ->relationship('user', 'email')
                        ->searchable()
                        ->preload()
                        ->required()
                        ->disabledOn('edit'),
                    Forms\Components\Select::make('hub')->options(Admin::hubs())->required()->default('zimbabwe')->selectablePlaceholder(false),
                    Forms\Components\TextInput::make('keywords')->maxLength(255)->helperText('For example "accountant" or "driver Harare".'),
                    Forms\Components\Select::make('frequency')
                        ->options(Admin::enum(AlertFrequency::class))
                        ->default(AlertFrequency::Daily->value)
                        ->required()
                        ->selectablePlaceholder(false),
                    Forms\Components\KeyValue::make('filters')
                        ->label('Extra filters')
                        ->keyLabel('Filter')
                        ->valueLabel('Value')
                        ->helperText('Optional, for example category = Accounting & Finance.')
                        ->columnSpanFull(),
                    Forms\Components\Toggle::make('is_active')->label('Active')->default(true),
                    Forms\Components\Placeholder::make('last_sent')
                        ->label('Last sent')
                        ->content(fn (?JobAlert $record): string => $record?->last_sent_at?->format('j M Y H:i') ?? 'Never'),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('user'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('user.email')->label('Account')->searchable()->weight('medium'),
                Tables\Columns\TextColumn::make('keywords')->searchable()->placeholder('Any job'),
                Admin::hubColumn(),
                Tables\Columns\TextColumn::make('frequency')->formatStateUsing(fn ($state) => Admin::label($state))->sortable(),
                Tables\Columns\IconColumn::make('is_active')->label('Active')->boolean()->sortable(),
                Tables\Columns\TextColumn::make('last_sent_at')->label('Last sent')->since()->placeholder('Never')->sortable(),
                Tables\Columns\TextColumn::make('created_at')->label('Added')->dateTime('j M Y H:i')->sortable()->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('updated_at')->label('Updated')->dateTime('j M Y H:i')->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('hub')->options(Admin::hubs()),
                Tables\Filters\SelectFilter::make('frequency')->options(Admin::enum(AlertFrequency::class)),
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
            'index' => Pages\ListJobAlerts::route('/'),
            'create' => Pages\CreateJobAlert::route('/create'),
            'edit' => Pages\EditJobAlert::route('/{record}/edit'),
        ];
    }
}
