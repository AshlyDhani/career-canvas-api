<?php

use App\Domains\Admin\Models\AdminAction;
use App\Domains\Aggregation\Models\Source;
use App\Domains\Aggregation\Models\SourceRun;
use App\Domains\Aggregation\Support\SourceReport;
use App\Domains\Jobs\Models\Job;
use App\Filament\Resources\JobResource\Pages\ListJobs;
use App\Filament\Resources\SourceResource;
use App\Filament\Resources\SourceResource\Pages\EditSource;
use App\Filament\Resources\SourceResource\Pages\ListSources;
use App\Filament\Resources\SourceResource\Widgets\SourceStats;
use Livewire\Livewire;

require_once __DIR__.'/PanelHelpers.php';

/*
| Job sources in the admin: the link each one is read from, how many jobs it
| brings, and which ones are failing (and why, in plain words).
*/

/**
 * One source in each situation the admin needs to tell apart.
 *
 * @return array<string, Source>
 */
function sourcesInEveryState(): array
{
    $source = fn (string $name, array $attributes = []): Source => Source::factory()->create($attributes + ['name' => $name, 'last_run_at' => now(), 'last_success_at' => now()]);
    $ran = fn (Source $source, array $attributes = []) => SourceRun::factory()->create(['source_id' => $source->id] + $attributes);
    $jobs = fn (Source $source, int $count, array $attributes = []) => Job::factory()->count($count)->create(['source_name' => $source->name] + $attributes);

    $working = $source('Working Board');
    $ran($working, ['listings_found' => 12, 'listings_created' => 3]);
    $jobs($working, 3);
    $jobs($working, 1, ['deadline_at' => now()->subDay()]);   // closed: stored, not live

    $blocked = $source('Blocked Board', ['last_success_at' => now()->subHours(20)]);
    $ran($blocked, ['started_at' => now()->subDay(), 'finished_at' => now()->subDay()]);
    SourceRun::factory()->failed()->count(2)->create(['source_id' => $blocked->id, 'started_at' => now()->subHour(), 'error' => "HTTP request returned status code 429:\n<!DOCTYPE html><html><head><title>Just a moment...</title>"]);
    $jobs($blocked, 2);

    // Still taken at every run, but its runs stopped finishing.
    $stale = $source('Stale Board', ['last_success_at' => now()->subDays(5)]);
    $ran($stale, ['started_at' => now()->subDays(5), 'finished_at' => now()->subDays(5)]);
    $ran($stale, ['status' => 'running', 'started_at' => now()->subMinutes(5), 'finished_at' => null]);
    $jobs($stale, 1);

    $empty = $source('Empty Board');
    $ran($empty, ['listings_found' => 0, 'listings_created' => 0]);

    $seasonal = $source('Seasonal Council', ['config' => ['may_be_empty' => true]]);
    $ran($seasonal, ['listings_found' => 0, 'listings_created' => 0]);

    return [
        'working' => $working,
        'blocked' => $blocked,
        'stale' => $stale,
        'empty' => $empty,
        'seasonal' => $seasonal,
        'new' => Source::factory()->create(['name' => 'New Board']),
        'off' => Source::factory()->disabled()->create(['name' => 'Off Board']),
        'robots' => Source::factory()->robotsDisallowed()->create(['name' => 'Robots Board']),
        'manual' => Source::factory()->create(['name' => 'Walk-ins', 'adapter' => 'manual']),
    ];
}

it('tells working, failing, empty, waiting and switched-off sources apart, with numbers', function () {
    $sources = sourcesInEveryState();
    $report = app(SourceReport::class);

    $state = fn (string $key): string => $report->for($sources[$key])['state'];

    expect($state('working'))->toBe(SourceReport::OK)
        ->and($state('blocked'))->toBe(SourceReport::FAILING)
        ->and($state('stale'))->toBe(SourceReport::FAILING)
        ->and($state('empty'))->toBe(SourceReport::EMPTY)
        ->and($state('seasonal'))->toBe(SourceReport::OK)        // allowed to have nothing
        ->and($state('new'))->toBe(SourceReport::WAITING)
        ->and($state('off'))->toBe(SourceReport::OFF)
        ->and($state('robots'))->toBe(SourceReport::OFF)
        ->and($state('manual'))->toBe(SourceReport::OFF)
        ->and($report->counts())->toBe(['ok' => 2, 'failing' => 2, 'empty' => 1, 'waiting' => 1, 'off' => 3])
        ->and($report->failingCount())->toBe(2);

    $working = $report->for($sources['working']);
    expect($working['live'])->toBe(3)
        ->and($working['total'])->toBe(4)
        ->and($working['new_week'])->toBe(3)
        ->and($working['reason'])->toBe('12 found at the last run, 3 of them new.');

    $blocked = $report->for($sources['blocked']);
    expect($blocked['live'])->toBe(2)
        ->and($blocked['failures'])->toBe(2)
        ->and($blocked['reason'])->toContain('code 429')->toContain('Failed 2 runs in a row.')
        ->and($blocked['reason'])->not->toContain('Just a moment');

    expect($report->for($sources['stale'])['reason'])->toContain('No successful run since 5 days ago')
        ->and($report->for($sources['empty'])['reason'])->toContain('finds no jobs');
});

it('puts a collector error in plain words', function (string $error, string $expected) {
    expect(SourceReport::explain($error))->toContain($expected);
})->with([
    ["HTTP request returned status code 403:\n<html>Forbidden</html>", 'blocking the collector (code 403)'],
    ['HTTP request returned status code 404', 'no longer exists on the site'],
    ['HTTP request returned status code 503: Service Unavailable', 'site itself is having problems (code 503)'],
    ['cURL error 6: Could not resolve host: www.example.com (see https://curl.se/libcurl/c/libcurl-errors.html)', 'website address cannot be found'],
    ['cURL error 28: Operation timed out after 30001 milliseconds', 'took too long to answer'],
    ['cURL error 60: SSL certificate problem: certificate has expired', 'could not connect'],
    ["No <a> matched the link selector\n<div>markup</div>", 'No matched the link selector'],
    ['', 'without saying why'],
]);

it('shows the link, the status and the job counts on the Sources screen', function () {
    panelAdmin();
    $sources = sourcesInEveryState();

    $this->get('/admin/sources')
        ->assertOk()
        ->assertSee('Sources being collected')
        ->assertSee('Working but no live jobs')
        ->assertSee('Live jobs from sources')
        ->assertSee('code 429')
        ->assertDontSee('Just a moment');

    Livewire::test(ListSources::class)
        ->assertCanSeeTableRecords($sources)
        // What needs attention comes first.
        ->assertCanSeeTableRecords([$sources['blocked'], $sources['stale'], $sources['empty'], $sources['new'], $sources['seasonal'], $sources['working']], inOrder: true)
        ->assertTableColumnStateSet('health', 'Failing', $sources['blocked'])
        ->assertTableColumnStateSet('health', 'Working', $sources['working'])
        ->assertTableColumnStateSet('health', 'No live jobs', $sources['empty'])
        ->assertTableColumnStateSet('health', 'Off', $sources['off'])
        ->assertTableColumnStateSet('live', 3, $sources['working'])
        ->assertTableColumnStateSet('new_week', 3, $sources['working'])
        // Found by its link as well as its name.
        ->searchTable(parse_url($sources['working']->feed_url, PHP_URL_HOST))
        ->assertCanSeeTableRecords([$sources['working']]);

    Livewire::test(SourceStats::class)->assertOk()->assertSeeInOrder(['Failing', '2', 'Open the Failing tab']);
});

it('has a tab for each state', function () {
    panelAdmin();
    $sources = sourcesInEveryState();

    Livewire::test(ListSources::class)
        ->set('activeTab', SourceReport::FAILING)
        ->assertCanSeeTableRecords([$sources['blocked'], $sources['stale']])
        ->assertCanNotSeeTableRecords([$sources['working'], $sources['empty'], $sources['off'], $sources['new']])
        ->set('activeTab', SourceReport::EMPTY)
        ->assertCanSeeTableRecords([$sources['empty']])
        ->assertCanNotSeeTableRecords([$sources['seasonal'], $sources['blocked']])
        ->set('activeTab', SourceReport::OFF)
        ->assertCanSeeTableRecords([$sources['off'], $sources['robots'], $sources['manual']])
        ->assertCanNotSeeTableRecords([$sources['working']]);
});

it('asks for one source, or all of them, to be checked at the next run', function () {
    $admin = panelAdmin();
    $sources = sourcesInEveryState();

    Livewire::test(ListSources::class)
        ->assertTableActionHidden('check', $sources['off'])
        ->assertTableActionHidden('check', $sources['manual'])
        ->callTableAction('check', $sources['blocked'])
        ->assertNotified('Blocked Board will be checked at the next run');

    // No "last run" time means due now; the history that says it is failing stays.
    expect($sources['blocked']->refresh()->last_run_at)->toBeNull()
        ->and($sources['blocked']->isDue())->toBeTrue()
        ->and($sources['working']->refresh()->last_run_at)->not->toBeNull()
        ->and(app(SourceReport::class)->for($sources['blocked'])['state'])->toBe(SourceReport::FAILING)
        ->and(AdminAction::where('action', 'request_source_check')->where('admin_user_id', $admin->id)->where('subject_id', $sources['blocked']->id)->exists())->toBeTrue();

    Livewire::test(ListSources::class)->callAction('check_all')->assertNotified('6 sources will be checked at the next run');

    expect(Source::whereNull('last_run_at')->pluck('name')->all())->toEqualCanonicalizing(['Working Board', 'Blocked Board', 'Stale Board', 'Empty Board', 'Seasonal Council', 'New Board', 'Robots Board', 'Off Board', 'Walk-ins'])
        // The ones that cannot be collected were not touched (theirs was empty to begin with).
        ->and(Source::query()->crawlable()->where('adapter', '!=', 'manual')->count())->toBe(6);
});

it('switches a source off and on from the list', function () {
    panelAdmin();
    $sources = sourcesInEveryState();

    Livewire::test(ListSources::class)->callTableAction('toggle', $sources['blocked'])->assertNotified('Blocked Board switched off');

    expect($sources['blocked']->refresh()->is_enabled)->toBeFalse()
        ->and(app(SourceReport::class)->for($sources['blocked'])['state'])->toBe(SourceReport::OFF);
});

it('shows how a source is doing on its edit page and saves a new link', function () {
    panelAdmin();
    $sources = sourcesInEveryState();

    $this->get(SourceResource::getUrl('edit', ['record' => $sources['blocked']]))
        ->assertOk()
        ->assertSee('How it is doing')
        ->assertSee('code 429')
        ->assertSee('Link the jobs are read from');

    Livewire::test(EditSource::class, ['record' => $sources['blocked']->getRouteKey()])
        ->fillForm(['feed_url' => 'https://blocked.example/new-jobs-page', 'fetch_frequency_minutes' => 720])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($sources['blocked']->refresh()->feed_url)->toBe('https://blocked.example/new-jobs-page')
        ->and($sources['blocked']->fetch_frequency_minutes)->toBe(720);
});

it('takes a source\'s jobs along when the source is renamed', function () {
    panelAdmin();
    $sources = sourcesInEveryState();

    Livewire::test(EditSource::class, ['record' => $sources['working']->getRouteKey()])
        ->fillForm(['name' => 'Working Board Zimbabwe'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(Job::where('source_name', 'Working Board Zimbabwe')->count())->toBe(4)
        ->and(Job::where('source_name', 'Working Board')->count())->toBe(0)
        ->and(Job::where('source_name', 'Blocked Board')->count())->toBe(2)
        ->and(app(SourceReport::class)->for($sources['working']->refresh())['live'])->toBe(3);
});

it('lists a source\'s jobs from the Jobs screen', function () {
    panelAdmin();
    $sources = sourcesInEveryState();

    $mine = Job::where('source_name', 'Working Board')->get();
    $theirs = Job::where('source_name', 'Blocked Board')->get();

    Livewire::test(ListJobs::class)
        ->filterTable('source_name', 'Working Board')
        ->assertCanSeeTableRecords($mine)
        ->assertCanNotSeeTableRecords($theirs);
});

it('flags trouble on the dashboard and the menu only while there is some', function () {
    panelAdmin();
    Source::factory()->create(['name' => 'Fine Board', 'last_run_at' => now(), 'last_success_at' => now()]);
    SourceRun::factory()->create(['source_id' => Source::first()->id]);
    Job::factory()->create(['source_name' => 'Fine Board']);

    $this->get('/admin')->assertOk()->assertDontSee('Job sources needing attention');
    expect(SourceResource::getNavigationBadge())->toBeNull();

    $broken = Source::factory()->create(['name' => 'Broken Board', 'last_run_at' => now()]);
    SourceRun::factory()->failed()->create(['source_id' => $broken->id, 'error' => 'cURL error 6: Could not resolve host: broken.example']);
    app(SourceReport::class)->refresh();

    $this->get('/admin')
        ->assertOk()
        ->assertSee('Job sources needing attention')
        ->assertSee('Broken Board')
        ->assertSee('website address cannot be found')
        ->assertDontSee('Fine Board');
    expect(SourceResource::getNavigationBadge())->toBe('1');
});

it('reports a stopped collector once instead of calling every source failing', function () {
    panelAdmin();
    $then = now()->subDays(4);

    $fine = Source::factory()->create(['name' => 'Fine Board', 'last_run_at' => $then, 'last_success_at' => $then]);
    SourceRun::factory()->create(['source_id' => $fine->id, 'started_at' => $then, 'finished_at' => $then, 'listings_found' => 7, 'listings_created' => 0]);
    Job::factory()->count(2)->create(['source_name' => 'Fine Board']);

    $report = app(SourceReport::class);

    expect($report->collector()['stalled'])->toBeTrue()
        ->and($report->collector()['overdue'])->toBe(1)
        ->and($report->collectorNotice())->toContain('The collector is not running: 1 source has been waiting to be collected, the longest for 3 days.')->toContain('scheduled task (cron)')
        ->and($report->for($fine)['state'])->toBe(SourceReport::OK)
        ->and($report->for($fine)['reason'])->toBe('Not checked since 4 days ago. 7 found at the last run, 0 of them new.')
        ->and($report->failingCount())->toBe(0)
        ->and(SourceResource::getNavigationBadge())->toBe('!');

    $this->get('/admin/sources')->assertOk()->assertSee('The collector is not running: 1 source has been waiting')->assertSee('1 source waiting to be collected');
    $this->get('/admin')->assertOk()->assertSee('Job sources needing attention')->assertSee('The collector is not running')->assertSee('No source is failing');

    // A few sources collected by hand a minute ago do not hide it.
    SourceRun::factory()->create(['source_id' => Source::factory()->create(['name' => 'Run By Hand', 'last_run_at' => now(), 'last_success_at' => now()])->id]);
    Job::factory()->create(['source_name' => 'Run By Hand']);
    $report->refresh();

    expect($report->collector()['stalled'])->toBeTrue()
        ->and($report->for($fine)['state'])->toBe(SourceReport::OK);

    // A source whose own last run failed is still failing, collector or no collector.
    $broken = Source::factory()->create(['name' => 'Broken Board', 'last_run_at' => $then]);
    SourceRun::factory()->failed()->create(['source_id' => $broken->id, 'started_at' => $then, 'error' => 'HTTP request returned status code 404']);
    $report->refresh();

    expect($report->for($broken)['state'])->toBe(SourceReport::FAILING)
        ->and(SourceResource::getNavigationBadge())->toBe('1');
});

it('knows a collector that never ran from sources that were only just added', function () {
    Source::factory()->create(['name' => 'Brand New']);
    $report = app(SourceReport::class);

    expect($report->collector()['stalled'])->toBeFalse()
        ->and($report->collectorNotice())->toBeNull();

    Source::query()->update(['created_at' => now()->subDays(2), 'updated_at' => now()->subDays(2)]);
    $report->refresh();

    expect($report->collector()['stalled'])->toBeTrue()
        ->and($report->collectorNotice())->toContain('has never run')
        ->and($report->for(Source::first())['reason'])->toBe('Not collected yet, and the collector is not running.');

    // Nothing to collect, nothing to warn about.
    Source::query()->update(['is_enabled' => false]);
    $report->refresh();

    expect($report->collector()['stalled'])->toBeFalse();
});

it('counts the jobs of two sources with one name once', function () {
    Source::factory()->create(['name' => 'Twin Board', 'last_run_at' => now(), 'last_success_at' => now()]);
    Source::factory()->disabled()->create(['name' => 'Twin Board']);
    Job::factory()->count(3)->create(['source_name' => 'Twin Board']);
    Job::factory()->create(['source_name' => 'Somewhere Else']);

    expect(app(SourceReport::class)->liveJobs())->toBe(3);
});
