<?php

namespace App\Filament\Resources;

use App\Domains\Web\Models\FaqGroup;
use App\Domains\Web\Support\Faqs;
use App\Filament\Resources\FaqGroupResource\Pages;
use App\Filament\Support\Admin;
use Closure;
use Filament\Forms;
use Filament\Forms\ComponentContainer;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;

/**
 * The questions and answers on /faq, one row per topic. A topic's questions
 * are written, ordered and switched on or off on its own page.
 *
 * The same answers are the page's FAQPage markup, so what is typed here is
 * also what a search engine reads.
 */
class FaqGroupResource extends Resource
{
    protected static ?string $model = FaqGroup::class;

    protected static ?string $navigationGroup = 'Content';

    protected static ?string $navigationIcon = 'heroicon-o-question-mark-circle';

    protected static ?string $navigationLabel = 'FAQs';

    protected static ?string $modelLabel = 'FAQ topic';

    protected static ?string $pluralModelLabel = 'FAQs';

    protected static ?string $slug = 'faqs';

    protected static ?int $navigationSort = 3;

    protected static ?string $recordTitleAttribute = 'title';

    /** Icons a topic can carry (names from resources/icons.php). */
    public const ICONS = [
        'circle-help' => 'Question mark',
        'search' => 'Search',
        'briefcase' => 'Briefcase',
        'send' => 'Paper plane',
        'file-text' => 'Document',
        'globe' => 'Globe',
        'ship' => 'Ship',
        'building-2' => 'Office building',
        'users' => 'People',
        'user' => 'Person',
        'graduation-cap' => 'Graduation cap',
        'shield-check' => 'Shield',
        'lock' => 'Padlock',
        'banknote' => 'Banknote',
        'credit-card' => 'Card',
        'mail' => 'Envelope',
        'phone' => 'Phone',
        'bell' => 'Bell',
        'megaphone' => 'Megaphone',
        'book-open' => 'Open book',
        'map-pin' => 'Map pin',
        'clock' => 'Clock',
        'calendar' => 'Calendar',
        'star' => 'Star',
        'rocket' => 'Rocket',
        'info' => 'Information',
    ];

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Topic')
                ->description('The heading the questions sit under on the FAQs page.')
                ->columns(2)
                ->schema([
                    Forms\Components\TextInput::make('title')
                        ->required()
                        ->maxLength(120)
                        ->placeholder('Finding a job'),
                    Forms\Components\Select::make('icon')
                        ->options(self::ICONS)
                        ->default(FaqGroup::DEFAULT_ICON)
                        ->required()
                        ->selectablePlaceholder(false)
                        ->native(false),
                    Forms\Components\TextInput::make('slug')
                        ->label('Link name')
                        ->maxLength(80)
                        ->rule(fn (?FaqGroup $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                            $slug = str((string) $value)->slug()->value();

                            if ($slug !== '' && FaqGroup::query()->where('slug', $slug)->when($record?->exists, fn (Builder $q) => $q->whereKeyNot($record->getKey()))->exists()) {
                                $fail('Another topic already uses this link name.');
                            }
                        })
                        ->dehydrateStateUsing(fn (?string $state, Get $get, ?FaqGroup $record): string => filled($state)
                            ? str($state)->slug()->value()
                            : FaqGroup::freeSlug((string) $get('title'), $record?->getKey()))
                        ->helperText('Used in links straight to this topic, as in /faq#finding-a-job. Leave blank to build it from the title. Changing it breaks links people have already shared.'),
                    Forms\Components\Toggle::make('is_active')
                        ->label('Show this topic on the page')
                        ->default(true)
                        ->inline(false),
                ]),

            Forms\Components\Section::make('Questions')
                ->description('In the order they appear on the page. Drag a question, or use its arrows, to move it.')
                ->schema([
                    Forms\Components\Placeholder::make('notation')
                        ->hiddenLabel()
                        ->content(fn (): HtmlString => self::guide()),
                    Forms\Components\Repeater::make('faqs')
                        ->relationship()
                        ->orderColumn('position')
                        ->hiddenLabel()
                        ->defaultItems(0)
                        ->collapsible()
                        // A question that is already written starts closed; a new one starts open.
                        ->collapsed(fn (?ComponentContainer $item): bool => filled($item?->getRawState()['question'] ?? null))
                        ->itemLabel(fn (array $state): string => (filled($state['question'] ?? null) ? (string) $state['question'] : 'New question')
                            .(($state['is_published'] ?? true) ? '' : ' (hidden)'))
                        ->addActionLabel('Add a question')
                        ->reorderableWithButtons()
                        ->deleteAction(fn (Forms\Components\Actions\Action $action) => $action->requiresConfirmation())
                        ->schema([
                            Forms\Components\TextInput::make('question')
                                ->required()
                                ->maxLength(255)
                                ->helperText('Write it the way someone would type it into a search engine. {site} becomes the site name.'),
                            Forms\Components\Textarea::make('answer')
                                ->required()
                                ->rows(7)
                                ->maxLength(5000)
                                ->live(onBlur: true)
                                ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                                    foreach (app(Faqs::class)->problems((string) $value) as $problem) {
                                        $fail($problem);
                                    }
                                }),
                            Forms\Components\Placeholder::make('preview')
                                ->label('How it reads on the page today')
                                ->content(fn (Get $get): HtmlString => self::preview((string) $get('answer'))),
                            Forms\Components\Toggle::make('is_published')
                                ->label('Show this question on the page')
                                ->default(true),
                        ]),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->withCount([
                'faqs',
                'faqs as hidden_count' => fn (Builder $faqs) => $faqs->where('is_published', false),
            ]))
            ->defaultSort('position')
            ->reorderable('position')
            ->paginated(false)
            ->emptyStateHeading('No topics yet')
            ->emptyStateDescription('Add a topic, then write its questions. "Restore the originals" brings back the set the site started with.')
            ->columns([
                Tables\Columns\TextColumn::make('title')
                    ->label('Topic')
                    ->weight('medium')
                    ->searchable()
                    ->description(fn (FaqGroup $record): string => '/faq#'.$record->slug),
                Tables\Columns\TextColumn::make('faqs_count')
                    ->label('Questions')
                    ->alignEnd()
                    ->description(fn (FaqGroup $record): ?string => (int) $record->hidden_count > 0 ? $record->hidden_count.' hidden' : null),
                Tables\Columns\ToggleColumn::make('is_active')->label('Shown'),
                Tables\Columns\TextColumn::make('updated_at')->label('Updated')->since(),
            ])
            ->actions([
                Admin::viewOnSite(fn (FaqGroup $record): ?string => $record->is_active ? url(Faqs::PATH).'#'.$record->slug : null),
                Tables\Actions\EditAction::make()->label('Edit questions'),
                Tables\Actions\DeleteAction::make()
                    ->modalDescription('The topic and every question under it are removed from the page.'),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListFaqGroups::route('/'),
            'create' => Pages\CreateFaqGroup::route('/create'),
            'edit' => Pages\EditFaqGroup::route('/{record}/edit'),
        ];
    }

    /** How to write an answer, shown above the questions. */
    private static function guide(): HtmlString
    {
        $code = fn (string $text): string => '<code style="font-size:.85em;padding:.1em .35em;border-radius:.3em;background:rgba(127,127,127,.15);white-space:nowrap">'.e($text).'</code>';

        $tokens = implode('', array_map(
            fn (string $token, string $meaning): string => '<li>'.$code($token).' '.e($meaning).'</li>',
            array_keys(Faqs::TOKENS),
            Faqs::TOKENS,
        ));

        return new HtmlString(
            '<details style="font-size:.875rem;line-height:1.6">'
            .'<summary style="cursor:pointer;font-weight:600">How to write an answer: links, paragraphs and live details</summary>'
            .'<div style="margin-top:.6rem;opacity:.85">'
            .'<p>Type the answer as plain text. Leave an empty line to start a new paragraph.</p>'
            .'<p style="margin-top:.5rem"><strong>Links</strong></p>'
            .'<ul style="list-style:disc;padding-left:1.25rem">'
            .'<li>'.$code('[free CV builder](/cv/builder)').' a page on this site: the words in square brackets, then the address in round brackets.</li>'
            .'<li>'.$code('[Paynow](https://www.paynow.co.zw)').' a page on another site.</li>'
            .'<li>'.$code('[job alerts](#alerts)').' the job alerts box at the foot of every page.</li>'
            .'<li>'.$code('[mining jobs](category:mining)').' a job category. The link shows only while the category has open jobs, so it never leads to an empty page.</li>'
            .'<li>'.$code('[Harare](town:harare)').' a town, in the same way.</li>'
            .'</ul>'
            .'<p style="margin-top:.5rem"><strong>Live details</strong>, filled in from the site each time the page is shown</p>'
            .'<ul style="list-style:disc;padding-left:1.25rem">'.$tokens.'</ul>'
            .'<p style="margin-top:.5rem">When a list has nothing to show, the sentence it sits in is left out.</p>'
            .'</div></details>'
        );
    }

    /** An answer as the page would show it now, for the box under the editor. */
    private static function preview(string $answer): HtmlString
    {
        if (trim($answer) === '') {
            return new HtmlString('<span style="opacity:.6">Nothing written yet.</span>');
        }

        $html = (string) Faqs::html(app(Faqs::class)->expand($answer));
        // The panel ships no styles for this markup, so the links and paragraphs carry their own.
        $html = str_replace(
            ['<a href=', '<p>'],
            ['<a target="_blank" rel="noopener" style="color:rgb(var(--primary-600));text-decoration:underline" href=', '<p style="margin:0 0 .6em">'],
            $html,
        );

        return new HtmlString('<div style="font-size:.875rem;line-height:1.6">'.$html.'</div>');
    }
}
