<?php

namespace App\Filament\Candidate\Pages;

use App\Domains\AutoApply\Models\AutoApplyProfile;
use App\Domains\AutoApply\Services\AutoApply;
use App\Domains\Candidate\Enums\DocumentType;
use App\Domains\Candidate\Models\Document;
use App\Filament\Candidate\Resources\DocumentResource;
use App\Filament\Support\Admin;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Number;
use InvalidArgumentException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Auto apply, as a job seeker sets it up: their own CV and cover letter (the
 * HTML files they designed), the pictures those show, the certificates to
 * attach, which jobs to apply to, and whether each application waits for
 * their Send or goes at once.
 */
class AutoApplySettings extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $navigationGroup = 'Job search';

    protected static ?string $navigationIcon = 'heroicon-o-paper-airplane';

    protected static ?string $navigationLabel = 'Auto apply';

    protected static ?string $title = 'Auto apply';

    protected static ?string $slug = 'auto-apply';

    protected static ?int $navigationSort = 7;

    protected static string $view = 'filament.candidate.auto-apply';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return (bool) config('auto_apply.enabled');
    }

    public function mount(): void
    {
        $this->fillForm();
    }

    public function profile(): AutoApplyProfile
    {
        return AutoApplyProfile::for(auth()->user());
    }

    public function form(Form $form): Form
    {
        $profile = $this->profile();
        $autoApply = app(AutoApply::class);
        $missing = $autoApply->missingPictures($profile);
        $pictures = array_column($profile->assets ?? [], 'name');
        $maxDaily = (int) config('auto_apply.max_daily_limit');

        return $form
            ->statePath('data')
            ->schema([
                Forms\Components\Section::make('Your CV and cover letter')
                    ->description('Upload each one as the HTML file you designed. Every application starts from these two files: the wording is adjusted to the job, the design and the facts stay yours.')
                    ->columns(2)
                    ->schema([
                        Forms\Components\FileUpload::make('cv_file')
                            ->label('CV (HTML file)')
                            ->storeFiles(false)
                            ->acceptedFileTypes(['text/html', 'text/plain', 'application/xhtml+xml'])
                            ->maxSize(4096)
                            ->helperText(self::templateLine($profile, 'cv')),
                        Forms\Components\FileUpload::make('cover_file')
                            ->label('Cover letter (HTML file)')
                            ->storeFiles(false)
                            ->acceptedFileTypes(['text/html', 'text/plain', 'application/xhtml+xml'])
                            ->maxSize(4096)
                            ->helperText(self::templateLine($profile, 'cover')),
                        Forms\Components\FileUpload::make('picture_files')
                            ->label('Pictures your files show')
                            ->multiple()
                            ->storeFiles(false)
                            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/svg+xml'])
                            ->maxSize(4096)
                            ->helperText($missing === []
                                ? 'Your photo, a QR code, a logo. Keep the file names the same as in your HTML.'
                                : new HtmlString('<span style="color:#b45309">Still needed, named in your files: <strong>'.e(implode(', ', $missing)).'</strong></span>')),
                        Forms\Components\CheckboxList::make('remove_pictures')
                            ->label('Pictures stored')
                            ->options(array_combine($pictures, $pictures))
                            ->helperText('Tick one to remove it when you save.')
                            ->visible($pictures !== []),
                    ]),

                Forms\Components\Section::make('Certificates and other documents')
                    ->description('Sent with every application, after the cover letter and the CV. Up to '.$autoApply->documentAllowance().' MB together.')
                    ->schema([
                        Forms\Components\CheckboxList::make('document_ids')
                            ->label('Attach these')
                            ->options(fn (): array => Document::query()
                                ->where('user_id', auth()->id())
                                ->latest()
                                ->get()
                                ->mapWithKeys(fn (Document $document) => [$document->id => $document->original_name.'  ('.(DocumentResource::TYPES[$document->type->value] ?? 'Document').', '.Number::fileSize((int) $document->size).')'])
                                ->all())
                            ->columns(2)
                            ->visible(fn (): bool => Document::query()->where('user_id', auth()->id())->exists()),
                        Forms\Components\FileUpload::make('certificate_files')
                            ->label('Upload certificates')
                            ->multiple()
                            ->storeFiles(false)
                            ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png'])
                            ->maxSize(10240)
                            ->helperText('PDF, JPG or PNG, up to 10 MB each. They are kept under Documents and ticked here.'),
                    ]),

                Forms\Components\Section::make('Which jobs')
                    ->description('Only adverts that take applications by email are answered. Each one is read first, and skipped if it is not a job you could credibly apply for.')
                    ->columns(2)
                    ->schema([
                        Forms\Components\Select::make('categories')
                            ->label('Fields')
                            ->multiple()
                            ->options(Admin::categoryNames())
                            ->searchable(),
                        Forms\Components\CheckboxList::make('hubs')
                            ->label('Jobs from')
                            ->options(Admin::hubs())
                            ->columns(3)
                            ->helperText('Leave all unticked for every kind.'),
                        Forms\Components\TagsInput::make('keywords')
                            ->label('Words in the job title')
                            ->placeholder('Type a word and press Enter')
                            ->helperText('For example: IT, systems, developer. Leave empty to consider every job in your fields.'),
                        Forms\Components\TagsInput::make('excluded_keywords')
                            ->label('Never apply when the title has')
                            ->placeholder('Type a word and press Enter')
                            ->helperText('For example: intern, attachment, graduate trainee.'),
                        Forms\Components\DatePicker::make('jobs_since')
                            ->label('Jobs listed since')
                            ->native(false)
                            ->minDate(now()->subDays(30)->startOfDay())
                            ->maxDate(now())
                            ->helperText('Older adverts are left alone.'),
                        Forms\Components\TextInput::make('daily_limit')
                            ->label('Applications a day, at most')
                            ->integer()
                            ->minValue(1)
                            ->maxValue($maxDaily)
                            ->required(),
                    ]),

                Forms\Components\Section::make('How it is sent')
                    ->columns(2)
                    ->schema([
                        Forms\Components\Radio::make('mode')
                            ->label('When an application is written')
                            ->options([
                                AutoApplyProfile::MODE_REVIEW => 'Email it to me first. I send it with one button.',
                                AutoApplyProfile::MODE_AUTO => 'Send it to the employer at once, with a copy to me.',
                            ])
                            ->descriptions([
                                AutoApplyProfile::MODE_AUTO => 'An application is still held for you when the advert asks for something you must do yourself, or the letter does not fit your page.',
                            ])
                            ->required()
                            ->columnSpanFull(),
                        Forms\Components\TextInput::make('sender_name')->label('Your name on the email')->required()->maxLength(120),
                        Forms\Components\TextInput::make('reply_to')->label('Your email')->email()->required()->maxLength(190)
                            ->helperText('Employers reply here, and your copy of every application comes here.'),
                        Forms\Components\Textarea::make('about')
                            ->label('Things to know that are not in your CV')
                            ->rows(4)
                            ->maxLength(3000)
                            ->placeholder("Notice period one month. Willing to relocate. Driver's licence class 4.")
                            ->helperText('Only true things: they may be used in your letters.')
                            ->columnSpanFull(),
                        Forms\Components\Toggle::make('enabled')
                            ->label('Auto apply is on')
                            ->disabled(! $profile->allowed)
                            ->helperText($profile->allowed
                                ? 'New adverts are checked several times an hour.'
                                : 'Not switched on for your account yet. Set everything up and save, then ask us to switch it on.')
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    public function save(): void
    {
        $data = $this->form->getState();
        $profile = $this->profile();
        $autoApply = app(AutoApply::class);
        $problems = [];

        foreach (['cv' => 'cv_file', 'cover' => 'cover_file'] as $which => $field) {
            foreach (self::uploads($data[$field] ?? null) as $file) {
                try {
                    $autoApply->setTemplate($profile, $which, (string) $file->get(), $file->getClientOriginalName());
                } catch (InvalidArgumentException $e) {
                    $problems[] = $e->getMessage();
                }
            }
        }

        foreach (self::uploads($data['picture_files'] ?? null) as $file) {
            try {
                $autoApply->addPicture($profile, $file->getClientOriginalName(), (string) $file->get());
            } catch (InvalidArgumentException $e) {
                $problems[] = $e->getMessage();
            }
        }

        foreach ((array) ($data['remove_pictures'] ?? []) as $name) {
            $autoApply->removePicture($profile, (string) $name);
        }

        $documentIds = array_map('intval', (array) ($data['document_ids'] ?? []));

        foreach (self::uploads($data['certificate_files'] ?? null) as $file) {
            $documentIds[] = Document::create([
                'user_id' => $profile->user_id,
                'type' => DocumentType::Certificate->value,
                'disk' => DocumentResource::DISK,
                'path' => $file->store("candidate/{$profile->user_id}/documents", DocumentResource::DISK),
                'original_name' => $file->getClientOriginalName(),
                'mime_type' => $file->getMimeType(),
                'size' => $file->getSize(),
            ])->id;
        }

        // Only the person's own documents, whatever was posted.
        $documents = Document::query()->where('user_id', $profile->user_id)->whereIn('id', $documentIds)->get();

        if ($documents->sum('size') > $autoApply->documentAllowance() * 1024 * 1024) {
            $problems[] = 'Your certificates and documents are over '.$autoApply->documentAllowance().' MB together, which is too much to email. Untick some.';
        }

        $profile->fill([
            'mode' => $data['mode'],
            'document_ids' => $documents->pluck('id')->values()->all(),
            'hubs' => array_values((array) ($data['hubs'] ?? [])),
            'categories' => array_values((array) ($data['categories'] ?? [])),
            'keywords' => self::words($data['keywords'] ?? []),
            'excluded_keywords' => self::words($data['excluded_keywords'] ?? []),
            'daily_limit' => (int) $data['daily_limit'],
            'about' => $data['about'] ?? null,
            'sender_name' => $data['sender_name'],
            'reply_to' => $data['reply_to'],
            'jobs_since' => filled($data['jobs_since'] ?? null) ? $data['jobs_since'] : ($profile->jobs_since ?? now()),
        ]);

        $wantsOn = $profile->allowed && ($data['enabled'] ?? false);

        if ($wantsOn && ! $profile->hasTemplates()) {
            $problems[] = 'Upload both your CV and your cover letter before switching auto apply on.';
            $wantsOn = false;
        }

        if ($wantsOn && ! $profile->hasFilter()) {
            $problems[] = 'Choose at least one field or one word in the job title before switching auto apply on.';
            $wantsOn = false;
        }

        if ($wantsOn && $problems !== []) {
            $wantsOn = (bool) $profile->getOriginal('enabled');
        }

        $profile->enabled = $wantsOn;
        $profile->save();

        $problems = [...$problems, ...$this->measure($profile, $autoApply)];

        $this->fillForm();

        if ($problems !== []) {
            Notification::make()->title('Saved, with something to fix')->body(implode(' ', $problems))->warning()->persistent()->send();

            return;
        }

        Notification::make()->title($profile->enabled ? 'Saved. Auto apply is on.' : 'Saved')->success()->send();
    }

    /** @return array<int, Action> */
    protected function getFormActions(): array
    {
        return [
            Action::make('save')->label('Save')->submit('save'),
        ];
    }

    /** @return array<int, Action> */
    protected function getHeaderActions(): array
    {
        return [
            $this->previewAction('cv', 'See my CV as a PDF'),
            $this->previewAction('cover', 'See my cover letter as a PDF'),
        ];
    }

    /** @param  'cv'|'cover'  $which */
    private function previewAction(string $which, string $label): Action
    {
        return Action::make("preview_{$which}")
            ->label($label)
            ->icon('heroicon-o-document-arrow-down')
            ->color('gray')
            ->visible(fn (): bool => app(AutoApply::class)->canPrint() && filled($this->profile()->{"{$which}_template"}))
            ->action(function () use ($which): ?StreamedResponse {
                try {
                    $pdf = app(AutoApply::class)->printTemplate($this->profile(), $which);
                } catch (Throwable $e) {
                    Notification::make()->title('It could not be printed just now')->body($e->getMessage())->danger()->send();

                    return null;
                }

                return response()->streamDownload(fn () => print ($pdf->bytes), $which === 'cv' ? 'CV.pdf' : 'Cover Letter.pdf', ['Content-Type' => 'application/pdf']);
            });
    }

    /**
     * Print the templates that have not been measured yet, and say what a
     * person should know about how their files print here.
     *
     * @return array<int, string>
     */
    private function measure(AutoApplyProfile $profile, AutoApply $autoApply): array
    {
        $notes = [];

        if (! $autoApply->canPrint()) {
            return $notes;
        }

        foreach (['cv' => 'CV', 'cover' => 'cover letter'] as $which => $label) {
            if (blank($profile->{"{$which}_template"}) || $profile->{"{$which}_pages"} !== null) {
                continue;
            }

            try {
                $pdf = $autoApply->printTemplate($profile, $which);

                if (($pdf->clipped ?? 0) > 0) {
                    $notes[] = "Some text in your {$label} runs past the end of a page and is cut off when printed. Use the button at the top to see it as a PDF.";
                }
            } catch (Throwable $e) {
                $notes[] = "Your {$label} could not be printed as a PDF: ".$e->getMessage();
            }
        }

        return $notes;
    }

    private function fillForm(): void
    {
        $profile = $this->profile();

        $this->form->fill([
            'enabled' => $profile->allowed && $profile->enabled,
            'mode' => $profile->mode ?: AutoApplyProfile::MODE_REVIEW,
            'document_ids' => $profile->document_ids ?? [],
            'hubs' => $profile->hubs ?? [],
            'categories' => $profile->categories ?? [],
            'keywords' => $profile->keywords ?? [],
            'excluded_keywords' => $profile->excluded_keywords ?? [],
            'daily_limit' => $profile->dailyLimit(),
            'about' => $profile->about,
            'sender_name' => $profile->sender_name ?: auth()->user()->name,
            'reply_to' => $profile->reply_to ?: auth()->user()->email,
            'jobs_since' => ($profile->jobs_since ?? now())->toDateString(),
            'remove_pictures' => [],
        ]);
    }

    /** @param  'cv'|'cover'  $which */
    private static function templateLine(AutoApplyProfile $profile, string $which): string
    {
        if (blank($profile->{"{$which}_template"})) {
            return 'Not uploaded yet.';
        }

        $pages = $profile->{"{$which}_pages"};

        return 'Stored: '.($profile->{"{$which}_template_name"} ?: 'your file')
            .($pages ? ', prints on '.$pages.' '.($pages === 1 ? 'page' : 'pages') : '')
            .'. Upload a new file to replace it.';
    }

    /** @return array<int, TemporaryUploadedFile> */
    private static function uploads(mixed $state): array
    {
        return array_values(array_filter(is_array($state) ? $state : [$state], fn ($file) => $file instanceof TemporaryUploadedFile));
    }

    /**
     * @return array<int, string>
     */
    private static function words(mixed $words): array
    {
        return array_values(array_unique(array_filter(array_map(fn ($word) => mb_substr(trim((string) $word), 0, 60), (array) $words))));
    }
}
