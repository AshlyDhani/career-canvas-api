<?php

namespace App\Filament\Resources;

use App\Domains\Admin\Services\AccountRemoval;
use App\Domains\Admin\Services\ApprovalService;
use App\Domains\Employer\Enums\CompanyClaimStatus;
use App\Domains\Employer\Enums\VerificationStatus;
use App\Domains\Employer\Models\EmployerProfile;
use App\Domains\Employer\Services\CompanyClaims;
use App\Domains\Shared\Enums\Role;
use App\Filament\Resources\EmployerProfileResource\Pages;
use App\Filament\Support\Admin;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Employer accounts: company details, contact and verification. */
class EmployerProfileResource extends Resource
{
    protected static ?string $model = EmployerProfile::class;

    protected static ?string $navigationGroup = 'Employers';

    protected static ?string $navigationIcon = 'heroicon-o-building-storefront';

    protected static ?string $navigationLabel = 'Employers';

    protected static ?string $modelLabel = 'employer';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'company_name';

    public static function getGloballySearchableAttributes(): array
    {
        return ['company_name', 'contact_email', 'user.email'];
    }

    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return ['Verification' => Admin::label($record->verification_status)];
    }

    public static function getNavigationBadge(): ?string
    {
        $pending = EmployerProfile::where('verification_status', VerificationStatus::Pending->value)
            ->orWhere('claim_status', CompanyClaimStatus::Pending->value)
            ->count();

        return $pending > 0 ? (string) $pending : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Awaiting verification or a company link';
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Company')
                ->columns(2)
                ->schema([
                    Forms\Components\Select::make('user_id')
                        ->label('Account')
                        ->relationship('user', 'email', fn (Builder $query) => $query->where('role', Role::Employer->value))
                        ->searchable()
                        ->preload()
                        ->required()
                        ->unique(ignoreRecord: true)
                        ->disabledOn('edit')
                        ->helperText('The employer user who signs in to manage this company. One company per account.'),
                    Forms\Components\TextInput::make('company_name')->required()->maxLength(255),
                    Admin::slug('company_name', EmployerProfile::class),
                    Forms\Components\TextInput::make('industry')->maxLength(255),
                    Forms\Components\TextInput::make('size')->maxLength(255)->placeholder('51-200'),
                    Forms\Components\TextInput::make('website')->url()->maxLength(255),
                    Forms\Components\TextInput::make('country')->maxLength(100),
                    Forms\Components\TextInput::make('location')->label('Town or city')->maxLength(255),
                    Forms\Components\Textarea::make('description')->rows(4)->maxLength(5000)->columnSpanFull(),
                    Forms\Components\TextInput::make('logo_url')->label('Logo image link')->url()->maxLength(1000)->columnSpanFull(),
                ]),

            Forms\Components\Section::make('Contact')
                ->columns(2)
                ->schema([
                    Forms\Components\TextInput::make('contact_email')->email()->maxLength(255),
                    Forms\Components\TextInput::make('contact_phone')->tel()->maxLength(255),
                ]),

            Forms\Components\Section::make('Verification')
                ->columns(2)
                ->description('Verified employers show a verified badge. Use the Verify and Reject buttons so the decision is logged.')
                ->schema([
                    Forms\Components\Select::make('verification_status')
                        ->options(Admin::enum(VerificationStatus::class))
                        ->default(VerificationStatus::Pending->value)
                        ->required()
                        ->selectablePlaceholder(false),
                    Forms\Components\DateTimePicker::make('verified_at')->seconds(false)->disabled()->dehydrated(false),
                ]),

            Forms\Components\Section::make('Company page')
                ->columns(2)
                ->visibleOn('edit')
                ->description('Which page on the site this employer\'s jobs are filed under. A link to a company we had already listed needs proof: a confirmed work email at the company\'s domain, or your approval (Approve link, on the Employers list).')
                ->schema([
                    Forms\Components\Placeholder::make('company_page')
                        ->label('Publishes under')
                        ->content(fn (?EmployerProfile $record): string => $record?->company?->name ?? 'No page yet: one is made when their first job goes live'),
                    Forms\Components\Placeholder::make('company_claim')
                        ->label('Link to a listed company')
                        ->content(fn (?EmployerProfile $record): string => self::claimSummary($record)),
                    Forms\Components\Placeholder::make('company_claim_evidence')
                        ->label('What we know')
                        ->columnSpanFull()
                        ->visible(fn (?EmployerProfile $record): bool => (bool) $record?->hasPendingClaim())
                        ->content(fn (?EmployerProfile $record): string => $record === null ? '' : implode(' ', app(CompanyClaims::class)->evidence($record))),
                ]),

            Forms\Components\Section::make('Careers page widget')
                ->collapsed()
                ->visibleOn('edit')
                ->description('Options the employer chose for the embeddable job list. Read only: the employer changes these in their portal.')
                ->schema([
                    Forms\Components\KeyValue::make('embed_settings')
                        ->hiddenLabel()
                        ->disabled()
                        ->dehydrated(false)
                        ->addable(false)
                        ->deletable(false)
                        ->editableKeys(false)
                        ->editableValues(false),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['user', 'company', 'claimedCompany'])->withCount('jobPosts'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('company_name')
                    ->label('Company')
                    ->searchable()
                    ->sortable()
                    ->weight('medium')
                    ->description(fn (EmployerProfile $record): ?string => $record->user?->email),
                Tables\Columns\TextColumn::make('industry')->placeholder('Not set')->toggleable(),
                Tables\Columns\TextColumn::make('location')->placeholder('Not set')->toggleable(isToggledHiddenByDefault: true),
                Admin::statusColumn('verification_status', 'Verification'),
                Admin::statusColumn('claim_status', 'Company link')
                    ->placeholder('Own page')
                    ->description(fn (EmployerProfile $record): ?string => $record->claim_status === null
                        ? null
                        : ($record->claimApproved() ? $record->company?->name : $record->claimedCompany?->name)),
                Tables\Columns\TextColumn::make('job_posts_count')->label('Posts')->sortable()->alignEnd(),
                Tables\Columns\TextColumn::make('created_at')->label('Joined')->since()->sortable(),
                Tables\Columns\TextColumn::make('contact_email')->searchable()->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('contact_phone')->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('website')->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('country')->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('verified_at')->dateTime('j M Y H:i')->sortable()->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('updated_at')->label('Updated')->dateTime('j M Y H:i')->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('verification_status')->label('Verification')->options(Admin::enum(VerificationStatus::class)),
                Tables\Filters\SelectFilter::make('claim_status')->label('Company link')->options(Admin::enum(CompanyClaimStatus::class)),
                Admin::dateFilter('created_at', 'Joined'),
            ])
            ->actions([
                self::approveClaimAction(),
                self::rejectClaimAction(),
                self::verifyAction(),
                self::rejectAction(),
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make()
                    ->modalDescription('Deletes the employer, their job posts and the applications to them. Their live listings are closed. The sign-in account is kept.')
                    ->using(function (EmployerProfile $record): bool {
                        app(AccountRemoval::class)->deleteEmployer(auth()->user(), $record);

                        return true;
                    }),
            ])
            ->bulkActions([]);
    }

    public static function verifyAction(): Tables\Actions\Action
    {
        return Tables\Actions\Action::make('verify')
            ->label('Verify')
            ->icon('heroicon-o-check-badge')
            ->color('success')
            ->requiresConfirmation()
            ->modalDescription('Marks this employer as verified.')
            ->visible(fn (EmployerProfile $record): bool => $record->verification_status !== VerificationStatus::Verified)
            ->action(function (EmployerProfile $record): void {
                app(ApprovalService::class)->approveEmployer(auth()->user(), $record);
                Notification::make()->title($record->company_name.' verified')->success()->send();
            });
    }

    public static function rejectAction(): Tables\Actions\Action
    {
        return Tables\Actions\Action::make('reject')
            ->label('Reject')
            ->icon('heroicon-o-x-mark')
            ->color('danger')
            ->form([
                Forms\Components\Textarea::make('note')->label('Reason (kept in the admin log)')->rows(2)->maxLength(500),
            ])
            ->modalHeading('Reject verification')
            ->visible(fn (EmployerProfile $record): bool => $record->verification_status !== VerificationStatus::Rejected)
            ->action(function (EmployerProfile $record, array $data): void {
                app(ApprovalService::class)->rejectEmployer(auth()->user(), $record, $data['note'] ?? null);
                Notification::make()->title($record->company_name.' rejected')->success()->send();
            });
    }

    /** "Yes, this employer recruits for the listed company they picked." */
    public static function approveClaimAction(): Tables\Actions\Action
    {
        return Tables\Actions\Action::make('approveClaim')
            ->label('Approve link')
            ->icon('heroicon-o-link')
            ->color('success')
            ->requiresConfirmation()
            ->modalHeading(fn (EmployerProfile $record): string => 'Link to '.($record->claimedCompany?->name ?? 'the company').'?')
            ->modalDescription(fn (EmployerProfile $record): string => implode(' ', app(CompanyClaims::class)->evidence($record))
                .' Approving files their jobs on that company\'s page and lets their profile set its logo and website.')
            ->modalSubmitActionLabel('Approve link')
            ->visible(fn (EmployerProfile $record): bool => $record->hasPendingClaim())
            ->action(function (EmployerProfile $record): void {
                $company = $record->claimedCompany?->name;
                app(CompanyClaims::class)->approve($record, CompanyClaims::METHOD_ADMIN, auth()->user());
                Notification::make()->title($record->company_name.' linked to '.$company)->success()->send();
            });
    }

    public static function rejectClaimAction(): Tables\Actions\Action
    {
        return Tables\Actions\Action::make('rejectClaim')
            ->label('Reject link')
            ->icon('heroicon-o-no-symbol')
            ->color('danger')
            ->form([
                Forms\Components\Textarea::make('note')->label('Reason (kept in the admin log)')->rows(2)->maxLength(500),
            ])
            ->modalHeading(fn (EmployerProfile $record): string => 'Do not link to '.($record->claimedCompany?->name ?? 'the company'))
            ->modalDescription('The employer keeps posting under a company page of their own, and is told by email.')
            ->visible(fn (EmployerProfile $record): bool => $record->hasPendingClaim())
            ->action(function (EmployerProfile $record, array $data): void {
                app(CompanyClaims::class)->reject($record, auth()->user(), $data['note'] ?? null);
                Notification::make()->title('Link rejected')->success()->send();
            });
    }

    /** One line on where a link to a listed company stands. */
    public static function claimSummary(?EmployerProfile $record): string
    {
        if ($record === null || $record->claim_status === null) {
            return 'None asked for';
        }

        $company = ($record->claimApproved() ? $record->company?->name : $record->claimedCompany?->name) ?? 'a company that was since removed';

        return match ($record->claim_status) {
            CompanyClaimStatus::Approved => 'Linked to '.$company.' ('
                .($record->claim_method === CompanyClaims::METHOD_EMAIL_DOMAIN ? 'work email at the company domain' : 'approved by an admin').')',
            CompanyClaimStatus::Rejected => 'Asked for '.$company.', rejected',
            default => 'Asked for '.$company.', waiting for a decision',
        };
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListEmployerProfiles::route('/'),
            'create' => Pages\CreateEmployerProfile::route('/create'),
            'edit' => Pages\EditEmployerProfile::route('/{record}/edit'),
        ];
    }
}
