<?php

namespace App\Filament\Resources;

use App\Domains\Admin\Services\AccountRemoval;
use App\Domains\Shared\Enums\Role;
use App\Filament\Resources\UserResource\Pages;
use App\Filament\Support\Admin;
use App\Models\User;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rules\Password;

/**
 * Sign-in accounts: candidates, employers and admins. Passwords are write only
 * (hashed by the model) and tokens are never shown. An admin cannot delete or
 * demote the account they are signed in with, so the panel can never be left
 * without the person using it.
 */
class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static ?string $navigationGroup = 'People';

    protected static ?string $navigationIcon = 'heroicon-o-users';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'email'];
    }

    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return ['Email' => $record->email, 'Role' => Admin::label($record->role)];
    }

    public static function isSelf(?Model $record): bool
    {
        return $record !== null && auth()->id() === $record->getKey();
    }

    public static function canDelete(Model $record): bool
    {
        return ! self::isSelf($record);
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Account')
                ->columns(2)
                ->schema([
                    Forms\Components\TextInput::make('name')->required()->maxLength(255),
                    Forms\Components\TextInput::make('email')
                        ->email()
                        ->required()
                        ->maxLength(255)
                        ->unique(ignoreRecord: true)
                        ->dehydrateStateUsing(fn (?string $state): string => mb_strtolower(trim((string) $state))),
                    Forms\Components\Select::make('role')
                        ->options(Admin::enum(Role::class))
                        ->default(Role::Candidate->value)
                        ->required()
                        ->selectablePlaceholder(false)
                        ->disabled(fn (?User $record): bool => self::isSelf($record))
                        ->dehydrated(fn (?User $record): bool => ! self::isSelf($record))
                        ->helperText(fn (?User $record): string => self::isSelf($record)
                            ? 'You cannot change your own role. Ask another admin.'
                            : 'Admins can sign in to this panel and manage everything.'),
                    Forms\Components\Toggle::make('email_verified')
                        ->label('Email verified')
                        ->inline(false)
                        ->default(true)
                        ->formatStateUsing(fn (?User $record): bool => $record === null ? true : $record->email_verified_at !== null)
                        ->dehydrated(false),
                ]),

            Forms\Components\Section::make('Password')
                ->columns(2)
                ->description(fn (string $operation): string => $operation === 'create'
                    ? 'Give the person this password to sign in with. It is stored hashed and cannot be read back.'
                    : 'Leave both boxes empty to keep the current password.')
                ->schema([
                    Forms\Components\TextInput::make('password')
                        ->password()
                        ->revealable()
                        ->autocomplete('new-password')
                        ->required(fn (string $operation): bool => $operation === 'create')
                        ->rule(Password::min(8))
                        ->maxLength(255)
                        ->same('password_confirmation')
                        ->dehydrated(fn (?string $state): bool => filled($state)),
                    Forms\Components\TextInput::make('password_confirmation')
                        ->label('Repeat password')
                        ->password()
                        ->revealable()
                        ->autocomplete('new-password')
                        ->required(fn (string $operation): bool => $operation === 'create')
                        ->dehydrated(false),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('name')->searchable()->sortable()->weight('medium'),
                Tables\Columns\TextColumn::make('email')->searchable()->sortable()->copyable(),
                Tables\Columns\TextColumn::make('role')
                    ->badge()
                    ->formatStateUsing(fn ($state) => Admin::label($state))
                    ->color(fn ($state): string => match ($state instanceof Role ? $state : Role::tryFrom((string) $state)) {
                        Role::Admin => 'danger',
                        Role::Employer => 'info',
                        default => 'gray',
                    })
                    ->sortable(),
                Tables\Columns\IconColumn::make('email_verified_at')->label('Verified')->boolean()->getStateUsing(fn (User $record): bool => $record->email_verified_at !== null),
                Tables\Columns\TextColumn::make('created_at')->label('Joined')->since()->sortable()
                    ->tooltip(fn (User $record): ?string => $record->created_at?->format('j M Y H:i')),
                Tables\Columns\TextColumn::make('updated_at')->label('Updated')->dateTime('j M Y H:i')->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('role')->options(Admin::enum(Role::class)),
                Tables\Filters\TernaryFilter::make('email_verified_at')->label('Email verified')->nullable(),
                Admin::dateFilter('created_at', 'Joined'),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make()
                    ->modalDescription('Deletes the account with everything it owns: profile, CVs, applications, alerts and, for an employer, the company and its job posts (their listings are closed).')
                    ->using(function (User $record): bool {
                        app(AccountRemoval::class)->deleteUser(auth()->user(), $record);

                        return true;
                    }),
            ])
            ->bulkActions([]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListUsers::route('/'),
            'create' => Pages\CreateUser::route('/create'),
            'edit' => Pages\EditUser::route('/{record}/edit'),
        ];
    }
}
