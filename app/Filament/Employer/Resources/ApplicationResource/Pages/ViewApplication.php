<?php

namespace App\Filament\Employer\Resources\ApplicationResource\Pages;

use App\Domains\Employer\Enums\ApplicationStatus;
use App\Domains\Employer\Models\Application;
use App\Domains\Employer\Services\Recruitment;
use App\Filament\Employer\Resources\ApplicationResource;
use App\Filament\Employer\Support\Hiring;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;

/** One applicant: everything they sent, your notes and interviews, and every action. */
class ViewApplication extends ViewRecord
{
    protected static string $resource = ApplicationResource::class;

    public function getTitle(): string
    {
        return $this->application()->displayName();
    }

    public function getSubheading(): ?string
    {
        return 'Applied for '.($this->application()->jobPost?->title ?? 'a job that was removed');
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('move')
                ->label('Move stage')
                ->icon('heroicon-o-arrows-right-left')
                ->modalWidth('md')
                ->form(fn (): array => Hiring::stageForm($this->application()->status))
                ->action(function (array $data): void {
                    app(Recruitment::class)->move($this->application(), ApplicationStatus::from($data['status']), (bool) ($data['notify'] ?? false));
                    $this->reload();
                    Notification::make()->title('Moved to '.$this->application()->status->label())->success()->send();
                }),
            Actions\Action::make('interview')
                ->label('Schedule interview')
                ->icon('heroicon-o-calendar-days')
                ->color('gray')
                ->form(Hiring::interviewForm())
                ->action(function (array $data): void {
                    app(Recruitment::class)->scheduleInterview($this->application(), auth()->user(), $data, (bool) ($data['notify'] ?? false), $data['message'] ?? null);
                    $this->reload();
                    Notification::make()->title('Interview scheduled')->success()->send();
                }),
            Actions\Action::make('note')
                ->label('Add note')
                ->icon('heroicon-o-pencil-square')
                ->color('gray')
                ->form(Hiring::noteForm())
                ->action(function (array $data): void {
                    app(Recruitment::class)->note($this->application(), auth()->user(), $data['body']);
                    $this->reload();
                    Notification::make()->title('Note added')->success()->send();
                }),
            Actions\ActionGroup::make([
                Actions\Action::make('score')
                    ->label('Rate and tag')
                    ->icon('heroicon-o-star')
                    ->modalWidth('md')
                    ->fillForm(fn (): array => ['rating' => $this->application()->rating, 'tags' => $this->application()->tags ?? []])
                    ->form(Hiring::scoreForm())
                    ->action(function (array $data): void {
                        $this->application()->update([
                            'rating' => filled($data['rating'] ?? null) ? (int) $data['rating'] : null,
                            'tags' => array_values(array_filter((array) ($data['tags'] ?? []))) ?: null,
                        ]);
                        $this->reload();
                        Notification::make()->title('Saved')->success()->send();
                    }),
                Actions\Action::make('message')
                    ->label('Email applicant')
                    ->icon('heroicon-o-envelope')
                    ->visible(fn (): bool => app(Recruitment::class)->canEmail($this->application()))
                    ->form(fn (): array => Hiring::messageForm($this->application()))
                    ->action(function (array $data): void {
                        $sent = app(Recruitment::class)->message($this->application(), $data['subject'], $data['body']);

                        if (! $sent) {
                            Notification::make()->title('The email could not be sent')->body('Please try again in a little while.')->danger()->send();

                            return;
                        }

                        // Keep a record of what was said, with the other notes.
                        app(Recruitment::class)->note($this->application(), auth()->user(), "Emailed: {$data['subject']}\n\n{$data['body']}");
                        $this->reload();
                        Notification::make()->title('Email sent')->success()->send();
                    }),
                Actions\Action::make('cv')
                    ->label('Download CV')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->action(function () {
                        $download = Hiring::cv($this->application());

                        if ($download === null) {
                            Notification::make()->title('No CV on file for this applicant')->warning()->send();
                        }

                        return $download;
                    }),
                Actions\EditAction::make()->label('Edit details'),
                Actions\DeleteAction::make(),
            ])
                ->label('More')
                ->icon('heroicon-o-ellipsis-horizontal')
                ->color('gray')
                ->button(),
        ];
    }

    private function application(): Application
    {
        /** @var Application */
        return $this->getRecord();
    }

    /** After an action, show the new stage, note or interview straight away. */
    private function reload(): void
    {
        $this->record = $this->application()->fresh();
    }
}
