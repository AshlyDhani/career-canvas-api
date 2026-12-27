<?php

namespace App\Filament\Employer\Pages;

use App\Domains\Employer\Models\EmployerProfile;
use App\Filament\Support\Admin;
use App\Filament\Support\Panels;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

/**
 * The careers widget: a snippet the employer pastes into their own website to
 * list their live jobs there. The token in the snippet is what identifies them,
 * so it can be replaced (old snippets stop working) or switched off.
 */
class WebsiteWidget extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $navigationGroup = 'Company';

    protected static ?string $navigationIcon = 'heroicon-o-code-bracket';

    protected static ?string $navigationLabel = 'Website widget';

    protected static ?string $title = 'Show your jobs on your own website';

    protected static ?string $slug = 'website-widget';

    protected static ?int $navigationSort = 2;

    protected static string $view = 'filament.employer.website-widget';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill($this->profile()->resolvedEmbedSettings());
    }

    public function form(Form $form): Form
    {
        return $form
            ->statePath('data')
            ->columns(4)
            ->schema([
                Forms\Components\Select::make('theme')
                    ->options(['auto' => 'Match the visitor', 'light' => 'Light', 'dark' => 'Dark'])
                    ->required()
                    ->selectablePlaceholder(false),
                Forms\Components\TextInput::make('max_jobs')->label('Jobs to show')->integer()->minValue(1)->maxValue(50)->required(),
                Forms\Components\Select::make('hub')->label('Only from')->options(Admin::hubs())->placeholder('All your jobs'),
                Forms\Components\Select::make('category')->label('Only category')->options(Admin::categoryNames())->searchable()->placeholder('All categories'),
            ]);
    }

    public function saveSettings(): void
    {
        $profile = $this->profile();
        $settings = array_merge($profile->resolvedEmbedSettings(), $this->form->getState());

        // White-labelling is not the employer's to switch.
        $settings['branding'] = $profile->resolvedEmbedSettings()['branding'];
        $settings['max_jobs'] = (int) $settings['max_jobs'];

        $profile->update(['embed_settings' => $settings]);

        Notification::make()->title('Widget settings saved')->success()->send();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('token')
                ->label(fn (): string => $this->profile()->embed_token ? 'Replace the code' : 'Create my code')
                ->icon('heroicon-o-key')
                ->requiresConfirmation(fn (): bool => filled($this->profile()->embed_token))
                ->modalDescription('A new code is made and the old one stops working at once. Any page using the old snippet shows nothing until you paste the new one.')
                ->action(function (): void {
                    $this->profile()->update(['embed_token' => EmployerProfile::newEmbedToken()]);
                    Notification::make()->title('Your snippet is ready')->success()->send();
                }),
            Action::make('revoke')
                ->label('Switch off')
                ->color('danger')
                ->requiresConfirmation()
                ->modalDescription('The widget stops showing your jobs on every website it is pasted into.')
                ->visible(fn (): bool => filled($this->profile()->embed_token))
                ->action(function (): void {
                    $this->profile()->update(['embed_token' => null]);
                    Notification::make()->title('Widget switched off')->success()->send();
                }),
        ];
    }

    public function getToken(): ?string
    {
        return $this->profile()->embed_token;
    }

    public function getScriptSnippet(): string
    {
        return '<script src="'.url('/embed.js').'" data-token="'.$this->getToken().'" data-theme="'.($this->data['theme'] ?? 'auto').'"></script>';
    }

    public function getIframeSnippet(): string
    {
        return '<iframe src="'.url('/embed/'.$this->getToken()).'?theme='.($this->data['theme'] ?? 'auto').'" title="Our latest jobs" width="100%" height="600" style="border:0" loading="lazy"></iframe>';
    }

    private function profile(): EmployerProfile
    {
        return Panels::employerProfile() ?? abort(404);
    }
}
