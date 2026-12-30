<?php

namespace App\Filament\Resources;

use App\Domains\AutoApply\Enums\ApplicationState;
use App\Domains\AutoApply\Models\AutoApplyProfile;
use App\Filament\Resources\AutoApplyProfileResource\Pages;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Who may use auto apply, and what each person's use of it comes to. A job
 * seeker sets everything else up themselves in their account; the one thing
 * decided here is whether they are allowed, because every application written
 * is paid for by the site.
 */
class AutoApplyProfileResource extends Resource
{
    protected static ?string $model = AutoApplyProfile::class;

    protected static ?string $navigationGroup = 'Candidates';

    protected static ?string $navigationIcon = 'heroicon-o-paper-airplane';

    protected static ?string $navigationLabel = 'Auto apply';

    protected static ?string $modelLabel = 'auto apply user';

    protected static ?string $slug = 'auto-apply';

    protected static ?int $navigationSort = 5;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query
                ->with('user')
                ->withCount([
                    'applications as sent_count' => fn (Builder $q) => $q->where('status', ApplicationState::Sent->value),
                    'applications as waiting_count' => fn (Builder $q) => $q->where('status', ApplicationState::Review->value),
                    'applications as read_count',
                ])
                ->withSum('applications as tokens_in', 'input_tokens')
                ->withSum('applications as tokens_out', 'output_tokens'))
            ->defaultSort('updated_at', 'desc')
            ->emptyStateHeading('Nobody uses auto apply yet')
            ->emptyStateDescription('Allow a job seeker with the button above, or wait for one to open Auto apply in their account.')
            ->columns([
                Tables\Columns\TextColumn::make('user.name')
                    ->label('Job seeker')
                    ->searchable()
                    ->weight('medium')
                    ->description(fn (AutoApplyProfile $record): ?string => $record->user?->email),
                Tables\Columns\ToggleColumn::make('allowed')->label('Allowed'),
                Tables\Columns\IconColumn::make('enabled')->label('Switched on')->boolean(),
                Tables\Columns\TextColumn::make('mode')
                    ->formatStateUsing(fn (?string $state): string => $state === AutoApplyProfile::MODE_AUTO ? 'Sends at once' : 'Approves each')
                    ->color('gray'),
                Tables\Columns\IconColumn::make('has_templates')
                    ->label('CV and letter')
                    ->state(fn (AutoApplyProfile $record): bool => $record->hasTemplates())
                    ->boolean(),
                Tables\Columns\TextColumn::make('sent_count')->label('Sent')->numeric()->sortable(),
                Tables\Columns\TextColumn::make('waiting_count')->label('Waiting')->numeric()->sortable(),
                Tables\Columns\TextColumn::make('read_count')->label('Adverts read')->numeric()->sortable(),
                Tables\Columns\TextColumn::make('tokens_in')
                    ->label('Tokens in / out')
                    ->state(fn (AutoApplyProfile $record): string => number_format((int) $record->tokens_in).' / '.number_format((int) $record->tokens_out))
                    ->toggleable(),
                Tables\Columns\TextColumn::make('last_checked_at')->label('Last run')->since()->placeholder('Never')->sortable(),
            ])
            ->filters([
                Tables\Filters\TernaryFilter::make('allowed'),
                Tables\Filters\TernaryFilter::make('enabled')->label('Switched on'),
            ])
            ->actions([])
            ->bulkActions([]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageAutoApplyProfiles::route('/'),
        ];
    }
}
