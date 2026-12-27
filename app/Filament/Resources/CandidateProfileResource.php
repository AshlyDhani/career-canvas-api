<?php

namespace App\Filament\Resources;

use App\Domains\Candidate\Models\CandidateProfile;
use App\Filament\Resources\CandidateProfileResource\Pages;
use App\Filament\Support\Admin;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Candidate profiles (what employers see in the talent pool). A profile is made
 * by the candidate when they sign up, so there is no "create" here: an admin
 * tidies or removes one.
 */
class CandidateProfileResource extends Resource
{
    protected static ?string $model = CandidateProfile::class;

    protected static ?string $navigationGroup = 'Candidates';

    protected static ?string $navigationIcon = 'heroicon-o-identification';

    protected static ?int $navigationSort = 2;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Profile')
                ->columns(2)
                ->schema([
                    Forms\Components\Placeholder::make('account')
                        ->label('Account')
                        ->content(fn (?CandidateProfile $record): string => $record?->user ? $record->user->name.' ('.$record->user->email.')' : 'None')
                        ->columnSpanFull(),
                    Forms\Components\TextInput::make('headline')->maxLength(255)->columnSpanFull(),
                    Forms\Components\Select::make('category')->options(Admin::categoryNames())->searchable(),
                    Forms\Components\TextInput::make('level')->maxLength(50),
                    Forms\Components\TextInput::make('location')->maxLength(255),
                    Forms\Components\TextInput::make('years_experience')->label('Years of experience')->numeric()->minValue(0)->maxValue(60),
                    Forms\Components\TextInput::make('availability')->maxLength(50),
                    Forms\Components\TextInput::make('education')->maxLength(255),
                    Forms\Components\Select::make('preferred_hub')->options(Admin::hubs())->required()->selectablePlaceholder(false),
                    Forms\Components\Textarea::make('summary')->rows(4)->columnSpanFull(),
                ]),

            Forms\Components\Section::make('Skills and preferences')
                ->columns(2)
                ->schema([
                    Forms\Components\TagsInput::make('skills')->columnSpanFull(),
                    Forms\Components\TagsInput::make('work_modes')->label('Work modes'),
                    Forms\Components\TagsInput::make('employment_types')->label('Employment types'),
                    Forms\Components\TextInput::make('salary_min')->label('Expected pay from')->numeric()->minValue(0),
                    Forms\Components\TextInput::make('salary_max')->label('Expected pay to')->numeric()->minValue(0),
                    Forms\Components\TextInput::make('salary_currency')->label('Currency')->length(3)->required(),
                ]),

            Forms\Components\Section::make('Contact details')
                ->columns(2)
                ->description('Private. Employers only see these after the candidate accepts a contact request.')
                ->schema([
                    Forms\Components\TextInput::make('contact_name')->maxLength(255),
                    Forms\Components\TextInput::make('contact_email')->email()->maxLength(255),
                    Forms\Components\TextInput::make('contact_phone')->tel()->maxLength(255),
                    Forms\Components\TextInput::make('contact_whatsapp')->tel()->maxLength(255),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('user'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('user.name')
                    ->label('Candidate')
                    ->searchable()
                    ->weight('medium')
                    ->description(fn (CandidateProfile $record): ?string => $record->user?->email),
                Tables\Columns\TextColumn::make('headline')->searchable()->limit(50)->placeholder('No headline'),
                Tables\Columns\TextColumn::make('category')->placeholder('Not set')->toggleable(),
                Tables\Columns\TextColumn::make('location')->placeholder('Not set')->toggleable(),
                Admin::hubColumn('preferred_hub'),
                Tables\Columns\TextColumn::make('created_at')->label('Joined')->since()->sortable(),
                Tables\Columns\TextColumn::make('user.email')->label('Email')->searchable()->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('level')->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('years_experience')->label('Years')->sortable()->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('availability')->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('updated_at')->label('Updated')->dateTime('j M Y H:i')->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('preferred_hub')->label('Hub')->options(Admin::hubs()),
                Tables\Filters\SelectFilter::make('category')->options(Admin::categoryNames())->searchable(),
                Admin::dateFilter('created_at', 'Joined'),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make()
                    ->modalDescription('Removes the profile from the talent pool. The sign-in account and CVs are kept.'),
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
            'index' => Pages\ListCandidateProfiles::route('/'),
            'edit' => Pages\EditCandidateProfile::route('/{record}/edit'),
        ];
    }
}
