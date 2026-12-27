<?php

namespace App\Filament\Pages;

use App\Domains\Admin\Services\AdminAudit;
use App\Domains\Admin\Services\GoogleAnalytics;
use App\Domains\Admin\Services\GoogleAnalyticsException;
use App\Domains\Admin\Services\SiteSettings;
use App\Domains\Seo\Services\SearchConsole;
use App\Domains\Seo\Services\SeoCaches;
use App\Domains\Seo\Services\SitemapService;
use App\Domains\Seo\Support\SeoTemplates;
use App\Domains\Seo\Support\Verification;
use Closure;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Forms\Components\Actions\Action as FieldAction;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Arr;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * SEO settings: what the whole site tells search engines, without a deploy.
 *
 *  - Site identity: the name, tagline, description and sharing image every
 *    page falls back to, and the organisation in the structured data.
 *  - Titles and descriptions: a wording pattern per kind of page (SeoTemplates).
 *  - Verification: the ownership codes of Google, Bing and the others.
 *  - Crawling and indexing: robots.txt additions, IndexNow, the Google key.
 *
 * Each value overrides its config('seo.*') default (from .env) through
 * SiteSettings; a field left blank falls back to that default. Settings for
 * one page are under Page overrides.
 */
class ManageSeo extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $navigationGroup = 'SEO';

    protected static ?string $navigationIcon = 'heroicon-o-adjustments-horizontal';

    protected static ?string $navigationLabel = 'SEO settings';

    protected static ?string $title = 'SEO settings';

    protected static ?string $slug = 'seo-settings';

    protected static ?int $navigationSort = 6;

    protected static string $view = 'filament.pages.site-settings';

    /** Settings shown as a switch: stored as "1", or not at all. */
    private const SWITCHES = ['seo_robots_block_ai', 'seo_google_indexing'];

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill($this->stored());
    }

    public function getSubheading(): ?string
    {
        return 'What the whole site tells search engines. For one page, use Page overrides.';
    }

    public function form(Form $form): Form
    {
        return $form
            ->statePath('data')
            ->schema([
                Forms\Components\Tabs::make('SEO settings')
                    ->id('seo')
                    ->persistTabInQueryString('tab')
                    ->tabs([
                        Forms\Components\Tabs\Tab::make('Site identity')
                            ->icon('heroicon-o-identification')
                            ->schema($this->identityTab()),
                        Forms\Components\Tabs\Tab::make('Titles and descriptions')
                            ->icon('heroicon-o-pencil-square')
                            ->schema($this->templatesTab()),
                        Forms\Components\Tabs\Tab::make('Verification')
                            ->icon('heroicon-o-check-badge')
                            ->schema($this->verificationTab()),
                        Forms\Components\Tabs\Tab::make('Crawling and indexing')
                            ->icon('heroicon-o-globe-alt')
                            ->schema($this->crawlingTab()),
                    ]),
            ]);
    }

    /** @return array<int, Forms\Components\Component> */
    private function identityTab(): array
    {
        return [
            Forms\Components\Section::make('How the site names itself')
                ->description('Used in the title of every page, on the home page in search results, in shared links and in emails.')
                ->columns(2)
                ->schema([
                    self::field('seo_site_name', 'Site name')->maxLength(60),
                    self::field('seo_twitter_handle', 'X (Twitter) handle')
                        ->regex('/^@?[A-Za-z0-9_]{1,15}$/')
                        ->validationMessages(['regex' => 'A handle looks like @zimbabwejobs.'])
                        ->dehydrateStateUsing(fn (?string $state): ?string => filled($state) ? '@'.ltrim(trim($state), '@') : null),
                    self::field('seo_site_tagline', 'Tagline')->maxLength(120)->columnSpanFull(),
                    Forms\Components\Textarea::make('seo_site_description')
                        ->label('Site description')
                        ->rows(3)
                        ->maxLength(300)
                        ->placeholder(SiteSettings::defaultFor('seo_site_description') ?? 'Not set')
                        ->helperText('What Google shows under the home page. Best under 160 characters. Blank uses the server default.')
                        ->columnSpanFull(),
                ]),

            Forms\Components\Section::make('Default sharing image')
                ->description('The picture a link shows on WhatsApp, Facebook, LinkedIn and X when the page has none of its own. 1200 by 630 pixels suits them all.')
                ->columns(2)
                ->schema([
                    self::field('seo_default_image', 'Image link')->url()->maxLength(500),
                    Forms\Components\FileUpload::make('seo_default_image_upload')
                        ->label('Or upload one')
                        ->image()
                        ->disk('public')
                        ->directory('seo')
                        ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                        ->maxSize(2048)
                        ->helperText('JPG, PNG or WebP, up to 2 MB. An upload replaces the link on the left.'),
                ]),

            Forms\Components\Section::make('Organisation')
                ->description('Who runs the site, as told to search engines in the structured data of the home page and every article. It feeds the panel Google shows beside a search for the brand.')
                ->columns(2)
                ->schema([
                    self::field('seo_org_name', 'Name'),
                    self::field('seo_org_legal_name', 'Registered name'),
                    self::field('seo_org_logo', 'Logo link')->url()->maxLength(500),
                    self::field('seo_org_email', 'Contact email')->email(),
                ]),
        ];
    }

    /** @return array<int, Forms\Components\Component> */
    private function templatesTab(): array
    {
        $shared = collect(SeoTemplates::SHARED)->map(fn (string $about, string $name): string => '{'.$name.'} '.$about)->implode(', ');

        $sections = [
            Forms\Components\Placeholder::make('templates_about')
                ->hiddenLabel()
                ->content(new HtmlString(
                    'Reword a whole kind of page at once. Write the text and put a placeholder in curly brackets where a value belongs, for example '
                    .'<code>{headline} in {location} | {site}</code>. A field left blank keeps the built-in wording, shown in grey. '
                    .'Every pattern can use: '.e($shared).'. Best lengths: 60 characters for a title, 160 for a description.'
                )),
        ];

        foreach (SeoTemplates::TYPES as $type => $meta) {
            $vars = $meta['vars'] === []
                ? 'No placeholders of its own.'
                : 'Placeholders: '.collect($meta['vars'])->map(fn (string $about, string $name): string => '{'.$name.'} '.$about)->implode('; ').'.';

            $sections[] = Forms\Components\Section::make($meta['label'])
                ->description($meta['where'])
                ->collapsible()
                ->collapsed(fn (Get $get): bool => blank($get("seo_tpl_{$type}_title")) && blank($get("seo_tpl_{$type}_description")))
                ->schema([
                    Forms\Components\TextInput::make("seo_tpl_{$type}_title")
                        ->label('Title')
                        ->maxLength(255)
                        ->placeholder($meta['title'])
                        ->rule(self::placeholderRule($type)),
                    Forms\Components\Textarea::make("seo_tpl_{$type}_description")
                        ->label('Description')
                        ->rows(2)
                        ->maxLength(500)
                        ->placeholder($meta['description'])
                        ->rule(self::placeholderRule($type))
                        ->helperText($vars),
                ]);
        }

        return $sections;
    }

    /** @return array<int, Forms\Components\Component> */
    private function verificationTab(): array
    {
        $code = fn (string $key, string $label, string $where): Forms\Components\TextInput => Forms\Components\TextInput::make($key)
            ->label($label)
            ->maxLength(500)
            ->placeholder(SiteSettings::defaultFor($key) ?? 'Not set')
            ->helperText($where)
            ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                if (filled($value) && Verification::code((string) $value) === '') {
                    $fail('That does not look like a verification code. Paste the meta tag the service shows you, or just the code inside content="...".');
                }
            })
            ->dehydrateStateUsing(fn (?string $state): ?string => filled($state) ? Verification::code($state) : null);

        return [
            Forms\Components\Section::make('Prove the site is yours')
                ->description('Each service gives you a "HTML tag" to add to the site. Paste the whole tag or just its code here and press Save, then press Verify on their side. The code is added to every page.')
                ->columns(2)
                ->schema([
                    $code('seo_verify_google', 'Google Search Console', 'search.google.com/search-console, Add property, URL prefix, HTML tag.'),
                    $code('seo_verify_bing', 'Bing Webmaster Tools', 'bing.com/webmasters, Add site, HTML meta tag. Covers Yahoo and DuckDuckGo too.'),
                    $code('seo_verify_yandex', 'Yandex Webmaster', 'webmaster.yandex.com, Add site, Meta tag.'),
                    $code('seo_verify_pinterest', 'Pinterest', 'Pinterest business settings, Claimed accounts, Websites.'),
                    $code('seo_verify_facebook', 'Facebook (Meta) domain', 'Meta Business settings, Brand safety, Domains, Meta tag.'),
                ]),
        ];
    }

    /** @return array<int, Forms\Components\Component> */
    private function crawlingTab(): array
    {
        return [
            Forms\Components\Section::make('robots.txt')
                ->description('The file that tells crawlers where they may go. The site already keeps them out of the admin, the account areas and the API, and points them at the sitemap. Add to that here.')
                ->schema([
                    Forms\Components\Toggle::make('seo_robots_block_ai')
                        ->label('Ask AI training crawlers to stay away')
                        ->helperText('Blocks '.implode(', ', SitemapService::AI_CRAWLERS).'. These collect pages to train AI models; they send no visitors. Google Search and Bing are not affected.'),
                    Forms\Components\Textarea::make('seo_robots_extra')
                        ->label('Extra lines')
                        ->rows(6)
                        ->maxLength(4000)
                        ->extraInputAttributes(['style' => 'font-family: ui-monospace, monospace;'])
                        ->placeholder("User-agent: AhrefsBot\nDisallow: /")
                        ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                            if (($problem = self::robotsProblem((string) $value)) !== null) {
                                $fail($problem);
                            }
                        })
                        ->helperText('Added after the built-in rules, as typed. One rule per line: User-agent, Allow, Disallow, Crawl-delay or Sitemap.'),
                ]),

            Forms\Components\Section::make('Tell search engines about new jobs')
                ->description('New, changed and closed job pages are sent to the search engines every ten minutes instead of waiting to be found. Needs the server\'s scheduled task (cron) to be running.')
                ->columns(2)
                ->schema([
                    self::field('seo_indexnow_key', 'IndexNow key (Bing, Yandex and others)')
                        ->regex('/^[A-Za-z0-9-]{8,128}$/')
                        ->validationMessages(['regex' => 'A key is 8 to 128 letters, digits or hyphens. Press the button to make one.'])
                        ->suffixAction(
                            FieldAction::make('generate_indexnow_key')
                                ->icon('heroicon-o-sparkles')
                                ->tooltip('Make a new key')
                                ->action(fn (Set $set) => $set('seo_indexnow_key', Str::lower(Str::random(32))))
                        )
                        ->helperText('Any key works: the site serves it at /indexnow-key.txt as proof. Make one, save, and Bing starts receiving new jobs.'),
                    Forms\Components\Toggle::make('seo_google_indexing')
                        ->label('Send job pages to Google')
                        ->inline(false)
                        ->helperText('Uses Google\'s Indexing API with the key below. The key\'s email must be an Owner of the Search Console property (Settings, Users and permissions), and the "Web Search Indexing API" must be enabled in Google Cloud.'),
                ]),

            Forms\Components\Section::make('Google connection')
                ->description('One Google key file serves the Insights page (Analytics), the Search performance page (Search Console) and job indexing. It is the same key as in Site settings: upload it in either place.')
                ->columns(2)
                ->schema([
                    Forms\Components\Placeholder::make('google_key_status')
                        ->label('Key')
                        ->content(fn (): string => ($email = app(GoogleAnalytics::class)->clientEmail()) !== null
                            ? 'On file for '.$email.'. Add that address as a user in Search Console.'
                            : 'No key file yet.'),
                    self::field('seo_search_console_property', 'Search Console property')
                        ->placeholder(app(SearchConsole::class)->property())
                        ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                            $value = trim((string) $value);

                            if ($value !== '' && preg_match('/^sc-domain:[a-z0-9.-]+\.[a-z]{2,}$/i', $value) !== 1 && ! filter_var($value, FILTER_VALIDATE_URL)) {
                                $fail('Enter the property as Search Console lists it: a full address such as https://example.co.zw/, or sc-domain:example.co.zw for a Domain property.');
                            }
                        })
                        ->helperText('Blank uses the site\'s own address. For a "Domain" property enter sc-domain:yourdomain.'),
                    Forms\Components\FileUpload::make('google_key_file')
                        ->label('Service-account key file (.json)')
                        ->storeFiles(false)
                        ->maxSize(64)
                        ->acceptedFileTypes(['application/json', 'text/plain', 'text/json'])
                        ->helperText('Upload once. The key is stored encrypted and never shown again; uploading another replaces it.')
                        ->columnSpanFull(),
                ]),
        ];
    }

    private static function field(string $key, string $label): Forms\Components\TextInput
    {
        $default = SiteSettings::defaultFor($key);

        return Forms\Components\TextInput::make($key)
            ->label($label)
            ->maxLength(255)
            ->placeholder($default ?? 'Not set')
            ->helperText($default !== null ? 'Blank uses the server default: '.Str::limit($default, 80) : 'Blank: none.');
    }

    /** A pattern may only use the placeholders its kind of page has. */
    private static function placeholderRule(string $type): Closure
    {
        return fn (): Closure => function (string $attribute, mixed $value, Closure $fail) use ($type): void {
            preg_match_all('/\{([^{}]*)\}/', (string) $value, $found);
            $known = array_merge(array_keys(SeoTemplates::SHARED), array_keys(SeoTemplates::TYPES[$type]['vars']));
            $unknown = array_diff(array_map('strtolower', $found[1]), $known);

            if ($unknown !== []) {
                $fail('Unknown placeholder: {'.implode('}, {', $unknown).'}. This kind of page has: {'.implode('}, {', $known).'}.');
            }
        };
    }

    /**
     * What is wrong with the extra robots.txt lines, or null. The one mistake
     * that matters most is caught by name: shutting every search engine out of
     * the whole site.
     */
    public static function robotsProblem(string $text): ?string
    {
        $agents = [];
        $inRules = false;

        foreach (preg_split('/\R/', trim($text)) ?: [] as $number => $line) {
            $line = trim((string) preg_replace('/#.*$/', '', $line));

            if ($line === '') {
                continue;
            }

            if (preg_match('/^(user-agent|allow|disallow|crawl-delay|sitemap|host|clean-param)\s*:\s*(.*)$/i', $line, $match) !== 1) {
                return 'Line '.($number + 1).' is not a robots.txt rule. Each line starts with User-agent:, Allow:, Disallow:, Crawl-delay: or Sitemap:.';
            }

            [$field, $value] = [strtolower($match[1]), trim($match[2])];

            if ($field === 'user-agent') {
                // A new group starts when a User-agent line follows rules.
                $agents = $inRules ? [$value] : [...$agents, $value];
                $inRules = false;

                continue;
            }

            if ($field === 'sitemap') {
                continue;
            }

            if ($agents === []) {
                return 'Line '.($number + 1).' has no "User-agent:" line above it, so it applies to no crawler.';
            }

            $inRules = true;

            if ($field === 'disallow' && $value === '/' && in_array('*', $agents, true)) {
                return 'Line '.($number + 1).' would shut every search engine out of the whole site. Name the crawler you want to block in the User-agent line instead of *.';
            }
        }

        return null;
    }

    /**
     * The saved SEO settings, in the shape the form is filled with.
     *
     * @return array<string, mixed>
     */
    private function stored(): array
    {
        $stored = array_filter(
            app(SiteSettings::class)->stored(),
            fn (string $key): bool => str_starts_with($key, 'seo_'),
            ARRAY_FILTER_USE_KEY,
        );

        foreach (self::SWITCHES as $key) {
            $stored[$key] = filter_var($stored[$key] ?? config(SiteSettings::MAP[$key]), FILTER_VALIDATE_BOOLEAN);
        }

        return $stored;
    }

    /** @return array<int, Action> */
    protected function getFormActions(): array
    {
        return [
            Action::make('save')->label('Save settings')->submit('save'),
        ];
    }

    /** @return array<int, Action> */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('robots')
                ->label('View robots.txt')
                ->icon('heroicon-o-arrow-top-right-on-square')
                ->color('gray')
                ->url(url('/robots.txt'), shouldOpenInNewTab: true),
            Action::make('sitemap')
                ->label('View sitemap')
                ->icon('heroicon-o-arrow-top-right-on-square')
                ->color('gray')
                ->url(url('/sitemap.xml'), shouldOpenInNewTab: true),
        ];
    }

    public function save(): void
    {
        $data = $this->form->getState();

        // The key file is not a setting like the others: it is checked, then
        // kept encrypted by the Analytics service, before anything is saved.
        $key = Arr::pull($data, 'google_key_file');
        $key = is_array($key) ? reset($key) : $key;
        $keyUploaded = false;

        if ($key instanceof TemporaryUploadedFile) {
            try {
                app(GoogleAnalytics::class)->saveCredentials((string) $key->get());
                $keyUploaded = true;
            } catch (GoogleAnalyticsException $e) {
                throw ValidationException::withMessages(['data.google_key_file' => $e->getMessage()]);
            }
        }

        // An uploaded sharing image becomes the image link.
        $image = Arr::pull($data, 'seo_default_image_upload');
        $image = is_array($image) ? reset($image) : $image;
        if (is_string($image) && $image !== '') {
            $data['seo_default_image'] = url('storage/'.ltrim($image, '/'));
        }

        foreach (self::SWITCHES as $switch) {
            // "0" is kept, so a switch can also turn a server default off.
            $data[$switch] = ($data[$switch] ?? false) ? '1' : '0';
        }

        Arr::forget($data, ['templates_about', 'google_key_status']);

        app(SiteSettings::class)->save($data);
        app(SeoCaches::class)->flush();
        app(SearchConsole::class)->flush();

        // Keys only: the values are not secrets, but the log stays small.
        app(AdminAudit::class)->record(auth()->user(), 'update_seo_settings', metadata: [
            'set' => array_merge(
                array_keys(array_filter($data, fn ($value) => filled($value) && $value !== '0')),
                $keyUploaded ? ['google_key_file'] : [],
            ),
        ]);

        // The new values count for the rest of this request too (placeholders, the form).
        app(SiteSettings::class)->apply();
        $this->form->fill($this->stored());

        Notification::make()
            ->title('SEO settings saved')
            ->body('The public page cache and the sitemaps were cleared, so the site shows the change now.')
            ->success()
            ->send();
    }
}
