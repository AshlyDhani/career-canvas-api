<?php

namespace App\Filament\Candidate\Pages;

use App\Domains\Candidate\Models\CandidateProfile;
use App\Filament\Support\Admin;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

/**
 * A job seeker's professional profile: what they do, what they are looking for
 * and how to reach them. Employers they apply to see it with the application.
 */
class MyProfile extends Page implements HasForms
{
    use InteractsWithForms;

    /** The fields that count towards "profile complete". */
    public const KEY_FIELDS = ['headline', 'category', 'location', 'years_experience', 'education', 'skills', 'summary', 'contact_phone'];

    protected static ?string $navigationGroup = 'My details';

    protected static ?string $navigationIcon = 'heroicon-o-user-circle';

    protected static ?string $navigationLabel = 'My profile';

    protected static ?string $title = 'My profile';

    protected static ?string $slug = 'my-profile';

    protected static ?int $navigationSort = 1;

    protected static string $view = 'filament.candidate.my-profile';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(): void
    {
        $user = auth()->user();
        $profile = $user->candidateProfile;

        $this->form->fill($profile
            ? $profile->makeVisible(['contact_name', 'contact_email', 'contact_phone', 'contact_whatsapp'])->toArray()
            : ['preferred_hub' => 'zimbabwe', 'salary_currency' => 'USD', 'contact_name' => $user->name, 'contact_email' => $user->email]);
    }

    /** 0 to 100: how much of the profile employers look at is filled in. */
    public static function completeness(?CandidateProfile $profile): int
    {
        if ($profile === null) {
            return 0;
        }

        $filled = collect(self::KEY_FIELDS)->filter(fn (string $field) => filled($profile->{$field}))->count();

        return (int) round($filled / count(self::KEY_FIELDS) * 100);
    }

    public function form(Form $form): Form
    {
        return $form
            ->statePath('data')
            ->schema([
                Forms\Components\Section::make('What you do')
                    ->columns(2)
                    ->schema([
                        Forms\Components\TextInput::make('headline')
                            ->maxLength(255)
                            ->placeholder('Accountant with 5 years in retail finance')
                            ->columnSpanFull(),
                        Forms\Components\Select::make('category')->label('Field')->options(Admin::categoryNames())->searchable(),
                        Forms\Components\Select::make('level')->options(['Entry' => 'Entry', 'Mid' => 'Mid', 'Senior' => 'Senior', 'Executive' => 'Executive']),
                        Forms\Components\TextInput::make('location')->label('Town or city')->maxLength(255),
                        Forms\Components\TextInput::make('years_experience')->label('Years of experience')->integer()->minValue(0)->maxValue(60),
                        Forms\Components\TextInput::make('education')->label('Highest qualification')->maxLength(255)->placeholder('BCom Accounting, University of Zimbabwe'),
                        Forms\Components\Select::make('availability')
                            ->options(['Immediately' => 'Immediately', '1 month' => '1 month', '3 months' => '3 months', 'Open to offers' => 'Open to offers']),
                        Forms\Components\TagsInput::make('skills')->placeholder('Type a skill and press Enter')->columnSpanFull(),
                        Forms\Components\Textarea::make('summary')->label('About you')->rows(4)->maxLength(5000)->columnSpanFull(),
                    ]),

                Forms\Components\Section::make('What you are looking for')
                    ->columns(3)
                    ->schema([
                        Forms\Components\Select::make('preferred_hub')->label('Jobs from')->options(Admin::hubs())->required()->selectablePlaceholder(false),
                        Forms\Components\Select::make('work_modes')->label('Work modes')->multiple()
                            ->options(['On-site' => 'On-site', 'Hybrid' => 'Hybrid', 'Remote' => 'Remote']),
                        Forms\Components\Select::make('employment_types')->label('Employment types')->multiple()
                            ->options(['Full-time' => 'Full-time', 'Part-time' => 'Part-time', 'Contract' => 'Contract', 'Internship' => 'Internship', 'Temporary' => 'Temporary']),
                        Forms\Components\TextInput::make('salary_min')->label('Expected pay from')->integer()->minValue(0),
                        Forms\Components\TextInput::make('salary_max')->label('Expected pay to')->integer()->minValue(0)->gte('salary_min'),
                        Forms\Components\TextInput::make('salary_currency')->label('Currency')->length(3)->required()
                            ->dehydrateStateUsing(fn (?string $state): string => strtoupper($state ?: 'USD')),
                    ]),

                Forms\Components\Section::make('How to reach you')
                    ->description('Shown to an employer when you apply to their job. In the CV database these stay hidden until you accept a contact request.')
                    ->columns(2)
                    ->schema([
                        Forms\Components\TextInput::make('contact_name')->label('Full name')->maxLength(255),
                        Forms\Components\TextInput::make('contact_email')->label('Email')->email()->maxLength(255),
                        Forms\Components\TextInput::make('contact_phone')->label('Phone')->tel()->maxLength(40)->placeholder('+263 77 123 4567'),
                        Forms\Components\TextInput::make('contact_whatsapp')->label('WhatsApp')->tel()->maxLength(40),
                    ]),
            ]);
    }

    /** @return array<int, Action> */
    protected function getFormActions(): array
    {
        return [
            Action::make('save')->label('Save profile')->submit('save'),
        ];
    }

    public function save(): void
    {
        $user = auth()->user();

        CandidateProfile::updateOrCreate(['user_id' => $user->id], $this->form->getState());
        $user->unsetRelation('candidateProfile');

        Notification::make()->title('Profile saved')->success()->send();
    }
}
