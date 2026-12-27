<?php

namespace App\Filament\Employer\Support;

use App\Domains\Candidate\Enums\DocumentType;
use App\Domains\Candidate\Models\Cv;
use App\Domains\Candidate\Models\Document;
use App\Domains\Candidate\Services\CvPdfService;
use App\Domains\Employer\Enums\ApplicationStatus;
use App\Domains\Employer\Models\Application;
use App\Domains\Employer\Models\ApplicationInterview;
use App\Domains\Employer\Models\JobPost;
use App\Filament\Support\Panels;
use Filament\Forms;
use Filament\Forms\Get;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\In;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Form pieces and lookups shared by the applicant screens: the list, the
 * applicant page and the interviews list all offer the same actions.
 */
final class Hiring
{
    /** Private disk that holds CVs an employer attached to an applicant. */
    public const CV_DISK = 'local';

    /**
     * The employer's jobs, newest first: id => title.
     *
     * @return array<int, string>
     */
    public static function jobOptions(): array
    {
        return JobPost::query()
            ->where('employer_profile_id', Panels::employerProfileId())
            ->latest()
            ->pluck('title', 'id')
            ->all();
    }

    /** @return array<int, Forms\Components\Component> */
    public static function stageForm(?ApplicationStatus $current = null): array
    {
        return [
            Forms\Components\Select::make('status')
                ->label('Move to')
                ->options(ApplicationStatus::employerOptions())
                ->default($current?->value)
                ->required()
                ->selectablePlaceholder(false),
            Forms\Components\Toggle::make('notify')
                ->label('Email the applicant about this')
                ->helperText('They get a short, polite update. Nothing is sent to applicants with no email address.')
                ->default(false),
        ];
    }

    /** @return array<int, Forms\Components\Component> */
    public static function noteForm(): array
    {
        return [
            Forms\Components\Textarea::make('body')
                ->label('Note')
                ->helperText('Only your company sees notes. The applicant never does.')
                ->required()
                ->rows(4)
                ->maxLength(5000),
        ];
    }

    /** @return array<int, Forms\Components\Component> */
    public static function interviewForm(bool $withInvite = true): array
    {
        return array_merge([
            Forms\Components\Grid::make(2)->schema([
                Forms\Components\DateTimePicker::make('scheduled_at')
                    ->label('Date and time')
                    ->seconds(false)
                    ->minutesStep(5)
                    ->required(),
                Forms\Components\Select::make('duration_minutes')
                    ->label('Length')
                    ->options([15 => '15 minutes', 30 => '30 minutes', 45 => '45 minutes', 60 => '1 hour', 90 => '1 hour 30', 120 => '2 hours'])
                    ->default(45)
                    ->required()
                    ->selectablePlaceholder(false),
                Forms\Components\Select::make('mode')
                    ->label('How')
                    ->options(ApplicationInterview::MODES)
                    ->default('in_person')
                    ->required()
                    ->live()
                    ->selectablePlaceholder(false),
                Forms\Components\TextInput::make('location')
                    ->label(fn (Get $get): string => match ($get('mode')) {
                        'phone' => 'Phone number to call',
                        'video' => 'Meeting link',
                        default => 'Address',
                    })
                    ->maxLength(500),
            ]),
            Forms\Components\Textarea::make('notes')
                ->label('Private notes')
                ->helperText('Panel members, what to ask. Not sent to the applicant.')
                ->rows(2)
                ->maxLength(5000),
        ], $withInvite ? [
            Forms\Components\Toggle::make('notify')
                ->label('Email the invitation to the applicant')
                ->default(true)
                ->live(),
            Forms\Components\Textarea::make('message')
                ->label('Add a line to the invitation (optional)')
                ->placeholder('Please bring your ID and certified copies of your certificates.')
                ->rows(2)
                ->maxLength(1000)
                ->visible(fn (Get $get): bool => (bool) $get('notify')),
        ] : []);
    }

    /** @return array<int, Forms\Components\Component> */
    public static function messageForm(?Application $application = null): array
    {
        return [
            Forms\Components\TextInput::make('subject')
                ->required()
                ->maxLength(150)
                ->default($application?->jobPost ? 'Your application: '.$application->jobPost->title : null),
            Forms\Components\Textarea::make('body')
                ->label('Message')
                ->required()
                ->rows(7)
                ->maxLength(5000)
                ->helperText('Sent from the site with your company name. Replies go to your company contact email.'),
        ];
    }

    /** @return array<int, Forms\Components\Component> */
    public static function scoreForm(): array
    {
        return [
            Forms\Components\Select::make('rating')
                ->options(self::ratingOptions())
                ->placeholder('Not rated'),
            Forms\Components\TagsInput::make('tags')
                ->placeholder('Type a tag and press Enter')
                ->helperText('Your own labels, for example "ACCA", "Available now", "Second choice".')
                ->nestedRecursiveRules(['max:40']),
        ];
    }

    /**
     * Details of an applicant the employer adds or imported. Site applicants
     * keep the details of their own account.
     *
     * @return array<int, Forms\Components\Component>
     */
    public static function applicantForm(): array
    {
        return [
            Forms\Components\Select::make('job_post_id')
                ->label('Job')
                ->options(fn (): array => self::jobOptions())
                ->searchable()
                ->required()
                // Only ever one of the employer's own jobs, whatever is posted.
                ->rule(fn (): In => Rule::in(array_keys(self::jobOptions()))),
            Forms\Components\Grid::make(2)->schema([
                Forms\Components\TextInput::make('applicant_name')->label('Full name')->required()->maxLength(250),
                Forms\Components\TextInput::make('applicant_email')->label('Email')->email()->maxLength(250),
                Forms\Components\TextInput::make('applicant_phone')->label('Phone')->tel()->maxLength(40),
                Forms\Components\Select::make('source')
                    ->label('How they applied')
                    ->options(array_diff_key(Application::SOURCES, ['site' => true]))
                    ->default('manual')
                    ->required()
                    ->selectablePlaceholder(false),
                Forms\Components\Select::make('status')
                    ->label('Stage')
                    ->options(ApplicationStatus::employerOptions())
                    ->default(ApplicationStatus::New->value)
                    ->required()
                    ->selectablePlaceholder(false),
                Forms\Components\Select::make('rating')->options(self::ratingOptions())->placeholder('Not rated'),
            ]),
            Forms\Components\TagsInput::make('tags')->placeholder('Type a tag and press Enter')->nestedRecursiveRules(['max:40']),
            Forms\Components\Textarea::make('cover_letter')->label('Cover letter or summary')->rows(4)->maxLength(5000),
            Forms\Components\FileUpload::make('cv_path')
                ->label('CV')
                ->disk(self::CV_DISK)
                ->directory('applications/'.Panels::employerProfileId())
                ->visibility('private')
                ->acceptedFileTypes([
                    'application/pdf',
                    'application/msword',
                    'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                ])
                ->maxSize(5120)
                ->storeFileNamesIn('cv_original_name')
                ->fetchFileInformation(false)
                ->previewable(false)
                ->downloadable(false)
                ->openable(false)
                ->helperText('PDF or Word, up to 5 MB. Kept private to your company.'),
        ];
    }

    /** @return array<int, string> */
    public static function ratingOptions(): array
    {
        return [5 => '5 - Excellent', 4 => '4 - Strong', 3 => '3 - Good', 2 => '2 - Weak', 1 => '1 - Not suitable'];
    }

    public static function stars(?int $rating): ?string
    {
        return $rating ? str_repeat('★', $rating).str_repeat('☆', 5 - $rating) : null;
    }

    /**
     * The applicant's CV as a download: the file the employer attached, or for
     * someone who applied on the site, the CV they built here or uploaded.
     * Null when there is none.
     */
    public static function cv(Application $application): ?StreamedResponse
    {
        $name = Str::slug($application->displayName()) ?: 'applicant';

        if (filled($application->cv_path) && Storage::disk(self::CV_DISK)->exists($application->cv_path)) {
            $extension = pathinfo((string) ($application->cv_original_name ?: $application->cv_path), PATHINFO_EXTENSION) ?: 'pdf';

            return Storage::disk(self::CV_DISK)->download($application->cv_path, "{$name}-cv.{$extension}");
        }

        if ($application->candidate_user_id === null) {
            return null;
        }

        $cv = Cv::query()
            ->where('user_id', $application->candidate_user_id)
            ->orderByDesc('is_primary')
            ->latest('updated_at')
            ->first();

        if ($cv !== null) {
            $pdf = app(CvPdfService::class)->render($cv);

            return response()->streamDownload(function () use ($pdf): void {
                echo $pdf->output();
            }, "{$name}-cv.pdf", ['Content-Type' => 'application/pdf']);
        }

        $document = Document::query()
            ->where('user_id', $application->candidate_user_id)
            ->where('type', DocumentType::CvUpload->value)
            ->latest()
            ->first();

        if ($document !== null && Storage::disk($document->disk)->exists($document->path)) {
            return Storage::disk($document->disk)->download($document->path, $document->original_name);
        }

        return null;
    }
}
