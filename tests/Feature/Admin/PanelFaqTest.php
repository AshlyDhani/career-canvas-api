<?php

use App\Domains\Admin\Models\AdminAction;
use App\Domains\Web\Models\Faq;
use App\Domains\Web\Models\FaqGroup;
use App\Filament\Resources\FaqGroupResource;
use App\Filament\Resources\FaqGroupResource\Pages\CreateFaqGroup;
use App\Filament\Resources\FaqGroupResource\Pages\EditFaqGroup;
use App\Filament\Resources\FaqGroupResource\Pages\ListFaqGroups;
use App\Models\User;
use Livewire\Livewire;

require_once __DIR__.'/PanelHelpers.php';

/*
| FAQs in the admin panel (Content group): the topics on /faq, and the
| questions written, ordered and hidden on each topic's page.
*/

beforeEach(function () {
    $this->withoutVite();
    config(['site.page_cache_ttl' => 0, 'seo.site.name' => 'Zimbabwe Jobs']);
});

/** The topic's edit page, and the repeater key of one of its questions. */
function faqEditor(string $slug): array
{
    $group = FaqGroup::query()->where('slug', $slug)->sole();

    return [$group, Livewire::test(EditFaqGroup::class, ['record' => $group->getRouteKey()])];
}

it('keeps the FAQ screens for admins only', function () {
    $this->get('/admin/faqs')->assertRedirect('/admin/login');

    $this->actingAs(User::factory()->employer()->create());
    $this->get('/admin/faqs')->assertForbidden();
});

it('lists the topics in page order with their question counts', function () {
    panelAdmin();

    $this->get(FaqGroupResource::getUrl('index'))
        ->assertOk()
        ->assertSeeInOrder(['Finding a job', 'Applying and staying safe', 'Your CV', 'Remote and cruise ship work', 'For employers'])
        ->assertSee('/faq#finding-a-job')
        ->assertSee('Restore the originals')
        ->assertSee('Add topic');

    expect(FaqGroupResource::getNavigationGroup())->toBe('Content')
        ->and(FaqGroupResource::getNavigationLabel())->toBe('FAQs');
});

it('opens a topic with its questions, the writing guide and a preview of each answer', function () {
    panelAdmin();
    $group = FaqGroup::query()->where('slug', 'cv-help')->sole();

    $this->get(FaqGroupResource::getUrl('edit', ['record' => $group]))
        ->assertOk()
        ->assertSee('Is the CV builder free?')
        ->assertSee('How to write an answer')
        ->assertSee('{top_fields}')
        ->assertSee('[mining jobs](category:mining)')
        ->assertSee('How it reads on the page today')
        // The preview shows the answer worked out, not the notation.
        ->assertSee('href="/cv/builder">free CV builder</a>', false);
});

it('saves an edited answer, shows it on the site and records who did it', function () {
    $admin = panelAdmin();
    [$group, $page] = faqEditor('cv-help');
    $faq = $group->faqs()->where('question', 'Is the CV builder free?')->sole();

    $page->set("data.faqs.record-{$faq->id}.answer", 'Yes, on {site}. Start with the [builder](/cv/builder).')
        ->set("data.faqs.record-{$faq->id}.question", 'Does the CV builder cost anything?')
        ->call('save')
        ->assertHasNoFormErrors();

    expect($faq->refresh()->answer)->toBe('Yes, on {site}. Start with the [builder](/cv/builder).')
        ->and($faq->question)->toBe('Does the CV builder cost anything?')
        ->and(Faq::query()->where('faq_group_id', $group->id)->count())->toBe(4);

    $this->get('/faq')->assertOk()
        ->assertSee('Does the CV builder cost anything?')
        ->assertSee('Yes, on Zimbabwe Jobs. Start with the <a href="/cv/builder">builder</a>.', false)
        ->assertDontSee('Is the CV builder free?');

    $log = AdminAction::query()->where('action', 'update_faqs')->sole();
    expect($log->admin_user_id)->toBe($admin->id)
        ->and($log->subject_id)->toBe($group->id);
});

it('refuses an answer with a placeholder or a field that does not exist', function (string $answer) {
    panelAdmin();
    [$group, $page] = faqEditor('cv-help');
    $faq = $group->faqs()->firstOrFail();
    $before = $faq->answer;

    $page->set("data.faqs.record-{$faq->id}.answer", $answer)
        ->call('save')
        ->assertHasFormErrors(["faqs.record-{$faq->id}.answer"]);

    expect($faq->refresh()->answer)->toBe($before);
})->with([
    'unknown placeholder' => ['Welcome to {sitename}.'],
    'unknown category' => ['See [jobs](category:no-such-field).'],
    'address that goes nowhere' => ['See [us](www.example.com).'],
]);

it('adds, hides, reorders and removes questions in one save', function () {
    panelAdmin();
    [$group, $page] = faqEditor('employers');
    $faqs = $group->faqs()->get();

    $state = [];
    // The last question moves to the top, the first is removed, the second is hidden.
    $state["record-{$faqs[3]->id}"] = $faqs[3]->only(['question', 'answer', 'is_published']);
    $state["record-{$faqs[1]->id}"] = ['is_published' => false] + $faqs[1]->only(['question', 'answer', 'is_published']);
    $state["record-{$faqs[2]->id}"] = $faqs[2]->only(['question', 'answer', 'is_published']);
    $state['new-question'] = ['question' => 'Do you check employers?', 'answer' => 'Yes. Every posting is reviewed.', 'is_published' => true];

    $page->set('data.faqs', $state)->call('save')->assertHasNoFormErrors();

    expect($group->faqs()->pluck('question')->all())->toBe([
        'How do I find candidates and CVs?',
        'How much does it cost to advertise a job on {site}?',
        'Can I show my vacancies on my own website?',
        'Do you check employers?',
    ])->and(Faq::query()->whereKey($faqs[0]->id)->exists())->toBeFalse();

    $this->get('/faq')->assertOk()
        ->assertSeeInOrder(['How do I find candidates and CVs?', 'Can I show my vacancies on my own website?', 'Do you check employers?'])
        ->assertDontSee('How do I post a job in Zimbabwe?')
        ->assertDontSee('How much does it cost to advertise a job on');
});

it('creates a topic with its first question and builds the link name', function () {
    panelAdmin();

    Livewire::test(CreateFaqGroup::class)
        ->fillForm(['title' => 'Working abroad', 'icon' => 'globe'])
        ->set('data.faqs', ['first' => ['question' => 'Can I work in South Africa?', 'answer' => 'See the [jobs page](/jobs).', 'is_published' => true]])
        ->call('create')
        ->assertHasNoFormErrors()
        ->assertRedirect(FaqGroupResource::getUrl('index'));

    $group = FaqGroup::query()->where('title', 'Working abroad')->sole();

    expect($group->slug)->toBe('working-abroad')
        ->and($group->position)->toBe(6)
        ->and($group->icon)->toBe('globe')
        ->and($group->faqs()->pluck('question')->all())->toBe(['Can I work in South Africa?']);

    $this->get('/faq')->assertOk()->assertSee('id="working-abroad"', false)->assertSee('Can I work in South Africa?');
});

it('refuses a link name another topic already uses', function () {
    panelAdmin();

    Livewire::test(CreateFaqGroup::class)
        ->fillForm(['title' => 'More on CVs', 'slug' => 'CV Help'])
        ->call('create')
        ->assertHasFormErrors(['slug']);

    // A topic keeps its own link name when it is saved again.
    [, $page] = faqEditor('cv-help');
    $page->fillForm(['title' => 'Your CV and cover letter'])->call('save')->assertHasNoFormErrors();

    expect(FaqGroup::query()->where('slug', 'cv-help')->sole()->title)->toBe('Your CV and cover letter');
});

it('switches a topic off from the list, reorders topics and deletes one', function () {
    panelAdmin();
    $groups = FaqGroup::query()->orderBy('position')->get();

    $list = Livewire::test(ListFaqGroups::class);
    $list->assertCanSeeTableRecords($groups);

    // Employers first, then the rest in their old order.
    $list->call('reorderTable', [$groups[4]->id, $groups[0]->id, $groups[1]->id, $groups[2]->id, $groups[3]->id]);
    expect(FaqGroup::query()->orderBy('position')->pluck('slug')->first())->toBe('employers');

    $groups[1]->update(['is_active' => false]);
    $list->callTableAction('delete', $groups[2]);

    expect(FaqGroup::query()->whereKey($groups[2]->id)->exists())->toBeFalse();

    $this->get('/faq')->assertOk()
        ->assertSeeInOrder(['For employers', 'Finding a job', 'Remote and cruise ship work'])
        ->assertDontSee('Applying and staying safe')
        ->assertDontSee('Is the CV builder free?');
});

it('restores the original questions after a confirmation', function () {
    $admin = panelAdmin();

    FaqGroup::query()->where('slug', 'employers')->sole()->delete();
    Faq::query()->firstOrFail()->update(['answer' => 'Changed.']);

    Livewire::test(ListFaqGroups::class)->callAction('restore')->assertHasNoActionErrors();

    expect(FaqGroup::query()->count())->toBe(5)
        ->and(Faq::query()->count())->toBe(26)
        ->and(Faq::query()->where('answer', 'Changed.')->exists())->toBeFalse()
        ->and(AdminAction::query()->where('action', 'restore_faqs')->where('admin_user_id', $admin->id)->exists())->toBeTrue();
});
