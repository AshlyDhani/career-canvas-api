<?php

namespace App\Filament\Employer\Pages;

use App\Domains\Employer\Enums\CompanyClaimStatus;
use App\Domains\Employer\Enums\VerificationStatus;
use App\Domains\Employer\Models\EmployerProfile;
use App\Domains\Employer\Services\CompanyClaims;
use App\Domains\Jobs\Models\Company;
use App\Filament\Support\Admin;
use App\Filament\Support\Panels;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;

/**
 * The employer's company: what candidates see beside each of their jobs. A new
 * employer account lands here first, because every job belongs to a company.
 */
class CompanyProfile extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $navigationGroup = 'Company';

    protected static ?string $navigationIcon = 'heroicon-o-building-office-2';

    protected static ?string $navigationLabel = 'Company profile';

    protected static ?string $title = 'Company profile';

    protected static ?string $slug = 'company-profile';

    protected static ?int $navigationSort = 1;

    protected static string $view = 'filament.employer.company-profile';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(): void
    {
        $profile = Panels::employerProfile();

        $this->form->fill($profile?->only([
            'company_name', 'industry', 'size', 'website', 'country', 'location',
            'description', 'logo_path', 'contact_email', 'contact_phone',
        ]) ?? ['country' => 'Zimbabwe', 'contact_email' => auth()->user()->email]);
    }

    public function getSubheading(): ?string
    {
        $profile = Panels::employerProfile();

        return match (true) {
            $profile === null => 'Tell candidates who you are. You can post jobs as soon as this is saved.',
            $profile->isVerified() => 'Verified employer. Your jobs show the verified badge.',
            $profile->verification_status === VerificationStatus::Rejected => 'We could not verify this company. Check the details and contact us.',
            default => 'Verification pending: we check new companies, usually within a working day.',
        };
    }

    public function form(Form $form): Form
    {
        return $form
            ->statePath('data')
            ->schema([
                // Only while setting up: afterwards the same picker is the
                // "Link a listed company" button at the top of the page.
                Forms\Components\Section::make('Is your company already listed?')
                    ->description('We list adverts from many companies already. Pick yours and your jobs appear on the same page, instead of a second one.')
                    ->icon('heroicon-o-magnifying-glass')
                    ->visible(fn (): bool => Panels::employerProfile() === null)
                    ->schema(self::claimFields(prefillName: true)),

                Forms\Components\Section::make('Company')
                    ->columns(2)
                    ->schema([
                        Forms\Components\TextInput::make('company_name')
                            ->required()
                            ->maxLength(255)
                            ->columnSpanFull()
                            ->live(onBlur: true)
                            ->afterStateUpdated(function (?string $state, Get $get, Set $set): void {
                                // Typed the exact name of a listed company without
                                // using the picker: pick it for them, and say so.
                                if (Panels::employerProfile() !== null || filled($get('claim_company_id'))) {
                                    return;
                                }

                                $match = app(CompanyClaims::class)->suggestion($state);
                                if ($match === null) {
                                    return;
                                }

                                $set('claim_company_id', $match->id);
                                if (blank($get('claim_email'))) {
                                    $set('claim_email', auth()->user()->email);
                                }

                                Notification::make()
                                    ->title($match->name.' is already listed')
                                    ->body('We picked it at the top of the form. Clear it there if yours is a different company.')
                                    ->info()
                                    ->send();
                            }),
                        Forms\Components\Select::make('industry')
                            ->options(array_combine(config('employer.industries'), config('employer.industries')))
                            ->searchable(),
                        Forms\Components\Select::make('size')
                            ->label('Number of employees')
                            ->options(array_combine(config('employer.sizes'), config('employer.sizes'))),
                        Forms\Components\TextInput::make('website')->url()->maxLength(255)->placeholder('https://example.co.zw'),
                        Forms\Components\TextInput::make('country')->maxLength(100),
                        Forms\Components\TextInput::make('location')->label('Town or city')->maxLength(255),
                        Forms\Components\FileUpload::make('logo_path')
                            ->label('Logo')
                            ->image()
                            ->disk('public')
                            ->directory('employers/'.(Panels::employerProfileId() ?: 'u'.auth()->id()).'/logo')
                            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                            ->maxSize((int) config('employer.max_logo_kb'))
                            ->helperText('JPG, PNG or WebP. Square works best.'),
                        Forms\Components\Textarea::make('description')
                            ->label('About the company')
                            ->rows(5)
                            ->maxLength(5000)
                            ->columnSpanFull(),
                    ]),

                Forms\Components\Section::make('Contact')
                    ->description('Where candidates and replies to your emails reach you.')
                    ->columns(2)
                    ->schema([
                        Forms\Components\TextInput::make('contact_email')->email()->maxLength(255),
                        Forms\Components\TextInput::make('contact_phone')->tel()->maxLength(30)->placeholder('+263 77 123 4567'),
                    ]),
            ]);
    }

    /** @return array<int, Action> */
    protected function getFormActions(): array
    {
        return [
            Action::make('save')->label(Panels::employerProfile() === null ? 'Save and continue' : 'Save changes')->submit('save'),
        ];
    }

    public function save(): void
    {
        $data = $this->form->getState();
        $user = auth()->user();
        $profile = Panels::employerProfile();
        $isNew = $profile === null;

        // The listed company they picked, if any: a request, not a profile field.
        $claimCompany = $isNew ? Company::find($data['claim_company_id'] ?? null) : null;
        $claimEmail = $data['claim_email'] ?? null;
        unset($data['claim_company_id'], $data['claim_email']);

        // The page address of the logo, as the public pages and the API use it.
        $data['logo_url'] = filled($data['logo_path'] ?? null)
            ? Storage::disk('public')->url($data['logo_path'])
            : null;

        if ($isNew) {
            $profile = EmployerProfile::create($data + [
                'user_id' => $user->id,
                'slug' => Admin::uniqueSlug($data['company_name'], EmployerProfile::class),
                // Verification is granted by an admin; it always starts pending.
                'verification_status' => VerificationStatus::Pending->value,
            ]);
        } else {
            $profile->update($data);
        }

        $user->unsetRelation('employerProfile');

        Notification::make()->title($isNew ? 'Company saved. You can post jobs now.' : 'Company profile saved')->success()->send();

        if ($claimCompany !== null) {
            $this->requestClaim($profile, $claimCompany, $claimEmail);
        }

        if ($isNew) {
            $this->redirect(Dashboard::getUrl());
        }
    }

    /**
     * The picker and the work email that goes with it. Used on the first-time
     * form and in the "Link a listed company" window.
     *
     * @return array<int, Forms\Components\Component>
     */
    private static function claimFields(bool $prefillName = false): array
    {
        return [
            Forms\Components\Select::make('claim_company_id')
                ->label('Find your company')
                ->placeholder('Type the company name')
                ->searchable()
                ->getSearchResultsUsing(fn (string $search): array => app(CompanyClaims::class)->search($search))
                ->getOptionLabelUsing(fn ($value): ?string => Company::find($value)?->name)
                ->noSearchResultsMessage('Not listed yet. Leave this empty and carry on.')
                ->searchPrompt('Type at least two letters')
                ->required(! $prefillName)
                ->live()
                ->afterStateUpdated(function ($state, Get $get, Set $set) use ($prefillName): void {
                    $company = Company::find($state);
                    if ($company === null) {
                        return;
                    }

                    if (blank($get('claim_email'))) {
                        $set('claim_email', auth()->user()->email);
                    }

                    // Save them retyping what the listing already says.
                    if ($prefillName) {
                        foreach (['company_name' => $company->name, 'website' => $company->website, 'location' => $company->location] as $field => $value) {
                            if (blank($get($field)) && filled($value)) {
                                $set($field, $value);
                            }
                        }
                    }
                })
                ->helperText($prefillName ? 'Not there? Leave this empty and fill in the form below.' : null),

            Forms\Components\TextInput::make('claim_email')
                ->label('Your work email')
                ->email()
                ->maxLength(255)
                ->required()
                ->visible(fn (Get $get): bool => filled($get('claim_company_id')))
                ->live(onBlur: true)
                ->helperText(function (Get $get): string {
                    $company = Company::find($get('claim_company_id'));

                    return $company === null
                        ? 'Use an address at your company\'s own domain.'
                        : app(CompanyClaims::class)->outlookText($company, $get('claim_email'));
                }),
        ];
    }

    private function requestClaim(EmployerProfile $profile, Company $company, ?string $email): void
    {
        $claims = app(CompanyClaims::class);
        $claims->request($profile, $company, $email);

        $note = Notification::make()->persistent();

        if ($claims->awaitsEmail($profile)) {
            $note->title('Check '.$profile->claim_email)
                ->body('We sent a link to confirm your work email. Open it to link '.$company->name.' to your account.')
                ->info();
        } else {
            $note->title('We are checking '.$company->name)
                ->body('We will confirm by hand that you recruit for this company, usually within a working day. You can post jobs in the meantime.')
                ->info();
        }

        $note->send();
    }

    /** @return array<int, Action> */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('linkCompany')
                ->label('Link a listed company')
                ->icon('heroicon-o-link')
                ->color('gray')
                ->visible(fn (): bool => ($profile = Panels::employerProfile()) !== null
                    && ! $profile->claimApproved()
                    && ! $profile->hasPendingClaim())
                ->modalHeading('Link a company that is already listed')
                ->modalDescription('If your company already has a page here from adverts we listed, link it and your jobs appear on that page.')
                ->modalSubmitActionLabel('Link this company')
                ->form(self::claimFields())
                ->action(function (array $data): void {
                    $company = Company::find($data['claim_company_id'] ?? null);

                    if ($company !== null) {
                        $this->requestClaim(Panels::employerProfile(), $company, $data['claim_email'] ?? null);
                    }
                }),

            Action::make('resendClaimEmail')
                ->label('Send the link again')
                ->icon('heroicon-o-envelope')
                ->color('gray')
                ->visible(fn (): bool => ($profile = Panels::employerProfile()) !== null
                    && app(CompanyClaims::class)->awaitsEmail($profile))
                ->action(function (): void {
                    $profile = Panels::employerProfile();
                    $key = 'company-claim-mail:'.$profile->id;

                    if (RateLimiter::tooManyAttempts($key, 3)) {
                        Notification::make()->title('Please wait a few minutes before asking again')->warning()->send();

                        return;
                    }

                    RateLimiter::hit($key, 600);
                    app(CompanyClaims::class)->sendConfirmation($profile);
                    Notification::make()->title('Link sent to '.$profile->claim_email)->success()->send();
                }),

            Action::make('cancelClaim')
                ->label('This is not my company')
                ->icon('heroicon-o-x-mark')
                ->color('gray')
                ->visible(fn (): bool => (bool) Panels::employerProfile()?->hasPendingClaim())
                ->requiresConfirmation()
                ->modalHeading('Withdraw the link request')
                ->modalDescription('Your jobs will appear under a company page of your own instead.')
                ->action(function (): void {
                    app(CompanyClaims::class)->cancel(Panels::employerProfile());
                    Notification::make()->title('Request withdrawn')->success()->send();
                }),
        ];
    }

    /**
     * Where the link to a listed company stands, for the box above the form.
     *
     * @return array{icon: string, color: string, heading: string, body: string, url: string|null}|null
     */
    public function claimNotice(): ?array
    {
        $profile = Panels::employerProfile();

        if ($profile === null || $profile->claim_status === null) {
            return null;
        }

        $company = $profile->claimApproved() ? $profile->company : $profile->claimedCompany;
        $name = $company?->name ?? 'that company';
        $url = $company !== null ? route('companies.show', $company->slug) : null;
        $claims = app(CompanyClaims::class);

        return match (true) {
            $profile->claimApproved() => [
                'icon' => 'heroicon-o-check-badge', 'color' => 'success', 'url' => $url,
                'heading' => 'Linked to '.$name,
                'body' => 'Your jobs appear on this company\'s page, next to the adverts already listed there.',
            ],
            $profile->claim_status === CompanyClaimStatus::Rejected => [
                'icon' => 'heroicon-o-exclamation-triangle', 'color' => 'danger', 'url' => null,
                'heading' => 'We could not link '.$name,
                'body' => 'We could not confirm that you recruit for this company, so your jobs appear under your own company page. Ask again with an email address at the company\'s own domain, or contact us.',
            ],
            $claims->awaitsEmail($profile) => [
                'icon' => 'heroicon-o-envelope', 'color' => 'warning', 'url' => $url,
                'heading' => 'Confirm your work email to link '.$name,
                'body' => 'We sent a link to '.$profile->claim_email.'. Open it to finish. Until then your jobs appear under your own company page.',
            ],
            default => [
                'icon' => 'heroicon-o-clock', 'color' => 'warning', 'url' => $url,
                'heading' => 'We are checking your link to '.$name,
                'body' => ($profile->claim_email_verified_at !== null ? 'Your work email is confirmed. ' : '')
                    .'We check these by hand, usually within a working day, and email you the result. You can post jobs in the meantime.',
            ],
        };
    }
}
