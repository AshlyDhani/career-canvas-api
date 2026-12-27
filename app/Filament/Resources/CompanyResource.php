<?php

namespace App\Filament\Resources;

use App\Domains\Admin\Services\AdminAudit;
use App\Domains\Jobs\Models\Company;
use App\Domains\Jobs\Services\CompanyMerger;
use App\Filament\Resources\CompanyResource\Pages;
use App\Filament\Support\Admin;
use App\Filament\Support\SeoAction;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/** Companies shown on job cards and at /companies. */
class CompanyResource extends Resource
{
    protected static ?string $model = Company::class;

    protected static ?string $navigationGroup = 'Jobs';

    protected static ?string $navigationIcon = 'heroicon-o-building-office-2';

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'industry'];
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Company')
                ->columns(2)
                ->schema([
                    Forms\Components\TextInput::make('name')->required()->maxLength(255),
                    Admin::slug('name', Company::class),
                    Forms\Components\TextInput::make('industry')->maxLength(255)
                        ->helperText('"Government" or "Public sector" shows the national coat of arms when the employer has no logo of its own.'),
                    Forms\Components\TextInput::make('size')->maxLength(255)->placeholder('51-200'),
                    Forms\Components\TextInput::make('location')->maxLength(255),
                    Forms\Components\TextInput::make('website')->url()->maxLength(255),
                    Forms\Components\Textarea::make('description')->rows(4)->columnSpanFull(),
                    Forms\Components\Toggle::make('is_featured')
                        ->label('Featured company')
                        ->helperText('Featured companies are shown first on the companies page.'),
                    Forms\Components\Placeholder::make('managed_by')
                        ->label('Managed by')
                        ->visibleOn('edit')
                        ->content(fn (?Company $record): string => self::managedBy($record) ?? 'Nobody: we list this company from its adverts')
                        ->helperText('An employer account linked here files its jobs on this page and sets the logo and website. The website is also what a work email is checked against when someone says this company is theirs.'),
                    Forms\Components\Placeholder::make('also_known_as')
                        ->label('Merged in')
                        ->visible(fn (?Company $record): bool => (bool) $record?->aliases()->exists())
                        ->content(fn (?Company $record): string => $record?->aliases->map(fn ($alias) => $alias->name ?: $alias->slug)->implode(', ') ?? '')
                        ->helperText('Companies merged into this one. Their old pages forward here and new adverts under those names are filed here.'),
                ]),

            Forms\Components\Section::make('Logo')
                ->columns(4)
                ->description('With a logo link the image is used. Without one, the initials are drawn on the background colour.')
                ->schema([
                    Forms\Components\TextInput::make('logo_url')->label('Logo image link')->url()->maxLength(1000)->columnSpanFull(),
                    Forms\Components\TextInput::make('logo')->label('Initials')->maxLength(4)->placeholder('AB'),
                    Forms\Components\ColorPicker::make('logo_bg')->label('Background'),
                    Forms\Components\ColorPicker::make('logo_fg')->label('Text colour'),
                    Forms\Components\Toggle::make('logo_bordered')->label('Outline')->inline(false),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->withCount('jobs')->with('employers.user'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\ImageColumn::make('logo_url')->label('')->circular()->size(32)
                    ->extraImgAttributes(['loading' => 'lazy']),
                Tables\Columns\TextColumn::make('name')->searchable()->sortable()->weight('medium'),
                Tables\Columns\TextColumn::make('industry')->searchable()->placeholder('Not set')->toggleable(),
                Tables\Columns\TextColumn::make('location')->placeholder('Not set')->toggleable(),
                Tables\Columns\TextColumn::make('jobs_count')->label('Jobs')->sortable()->alignEnd(),
                Tables\Columns\TextColumn::make('managed_by')
                    ->label('Managed by')
                    ->getStateUsing(fn (Company $record): ?string => self::managedBy($record))
                    ->placeholder('Auto listed')
                    ->toggleable(),
                Tables\Columns\IconColumn::make('is_featured')->label('Featured')->boolean()->sortable(),
                Tables\Columns\TextColumn::make('created_at')->label('Added')->since()->sortable(),
                Tables\Columns\TextColumn::make('website')->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('size')->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('slug')->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('updated_at')->label('Updated')->dateTime('j M Y H:i')->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\TernaryFilter::make('is_featured')->label('Featured'),
                Tables\Filters\TernaryFilter::make('has_jobs')
                    ->label('Has jobs')
                    ->queries(
                        true: fn (Builder $query) => $query->has('jobs'),
                        false: fn (Builder $query) => $query->doesntHave('jobs'),
                    ),
                Tables\Filters\TernaryFilter::make('managed')
                    ->label('Managed by an employer')
                    ->queries(
                        true: fn (Builder $query) => $query->has('employers'),
                        false: fn (Builder $query) => $query->doesntHave('employers'),
                    ),
                Tables\Filters\TernaryFilter::make('has_logo')
                    ->label('Has logo image')
                    ->queries(
                        true: fn (Builder $query) => $query->whereNotNull('logo_url'),
                        false: fn (Builder $query) => $query->whereNull('logo_url'),
                    ),
                Admin::dateFilter(),
            ])
            ->actions([
                Admin::viewOnSite(fn (Company $record): string => route('companies.show', $record->slug)),
                SeoAction::make(fn (Company $record): string => '/companies/'.$record->slug),
                self::mergeAction(),
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make()
                    ->modalDescription('The company page is removed. Its jobs stay on the site without a company.'),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    /**
     * Fold a duplicate into the company it really is ("Econet" into "Econet
     * Wireless Zimbabwe"). See CompanyMerger for what moves.
     */
    public static function mergeAction(): Tables\Actions\Action
    {
        return Tables\Actions\Action::make('merge')
            ->label('Merge')
            ->icon('heroicon-o-arrows-pointing-in')
            ->color('gray')
            ->modalHeading(fn (Company $record): string => 'Merge '.$record->name.' into another company')
            ->modalDescription('Its jobs and any employer account move to the company you pick, and this one is removed. Its old page forwards to the other, and new adverts under this name are filed there too. This cannot be undone.')
            ->modalSubmitActionLabel('Merge')
            ->form([
                Forms\Components\Select::make('into')
                    ->label('Keep this company')
                    ->placeholder('Type the name of the company to keep')
                    ->required()
                    ->searchable()
                    ->getSearchResultsUsing(fn (string $search, Company $record): array => self::mergeTargets($search, $record))
                    ->getOptionLabelUsing(fn ($value): ?string => Company::find($value)?->name),
            ])
            ->action(function (Company $record, array $data): void {
                $into = Company::find($data['into'] ?? null);

                if ($into === null || $into->is($record)) {
                    Notification::make()->title('Pick a different company to keep')->danger()->send();

                    return;
                }

                $name = $record->name;
                $moved = app(CompanyMerger::class)->merge($record, $into);
                app(AdminAudit::class)->record(auth()->user(), 'merge_company', $into, null, ['merged' => $name, 'jobs_moved' => $moved]);

                Notification::make()
                    ->title($name.' merged into '.$into->name)
                    ->body($moved.' '.Str::plural('job', $moved).' moved.')
                    ->success()
                    ->send();
            });
    }

    /**
     * Other companies matching a search, for the merge picker: id => label.
     *
     * @return array<int, string>
     */
    private static function mergeTargets(string $search, Company $except): array
    {
        $like = '%'.addcslashes(mb_strtolower(trim($search)), '%_\\').'%';

        return Company::query()
            ->whereKeyNot($except->getKey())
            ->whereRaw('lower(name) like ?', [$like])
            ->withCount('jobs')
            ->orderByDesc('jobs_count')
            ->orderBy('name')
            ->limit(25)
            ->get()
            ->mapWithKeys(fn (Company $company) => [
                $company->id => $company->name.' ('.$company->jobs_count.' '.Str::plural('job', $company->jobs_count).', /companies/'.$company->slug.')',
            ])
            ->all();
    }

    /** The employer accounts that publish under a company, by sign-in email. */
    private static function managedBy(?Company $record): ?string
    {
        $emails = $record?->employers
            ->map(fn ($employer) => $employer->user?->email ?? $employer->company_name)
            ->filter()
            ->implode(', ');

        return filled($emails) ? $emails : null;
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCompanies::route('/'),
            'create' => Pages\CreateCompany::route('/create'),
            'edit' => Pages\EditCompany::route('/{record}/edit'),
        ];
    }
}
