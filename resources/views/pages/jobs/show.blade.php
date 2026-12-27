@extends('layouts.app')

@php
    $closed = $job->isClosed();
    $company = $job->company?->name;
    $location = $job->location_label ?: ($job->is_remote ? 'Remote' : 'Zimbabwe');
    $salary = $job->salary_display ?: ($job->salary_is_competitive ? 'Competitive' : null);
    $hubSlug = $job->hub?->slug;
    // Lets partner promotions aimed at a hub or a category show on this job.
    app(\App\Domains\Admin\Services\Promotions::class)->context($hubSlug, $job->category?->slug);
    // The listing this job belongs to: its hub, and its category within that hub.
    $listingUrl = $hubSlug ? '/'.$hubSlug : '/jobs';
    $categoryUrl = $job->category && $hubSlug ? route('hub.category', [$hubSlug, $job->category->slug], false) : null;
    $primary = 'inline-flex items-center justify-center gap-2 rounded-xl bg-lime px-6 py-3 text-sm font-bold text-lime-foreground shadow-lg transition-all hover:brightness-105 active:scale-[0.98]';
    $facts = array_filter([
        ['map-pin', 'Location', $location],
        ['briefcase', 'Job type', $job->employment_type],
        ['badge-dollar-sign', 'Salary', $salary],
        ['building-2', 'Category', $job->category?->name],
        ['clock', 'Posted', $job->published_at?->format('j M Y')],
        ['calendar', $closed ? 'Closed' : 'Closing date', $job->deadline_at?->format('j M Y')],
    ], fn ($f) => filled($f[2]));
    $section = 'font-display text-lg font-semibold tracking-tight text-foreground';
@endphp

@section('content')
<div class="bg-background">
    <section class="border-b border-border/60 bg-surface">
        <div class="mx-auto max-w-7xl px-6 py-8">
            <nav aria-label="Breadcrumb" class="flex items-center gap-1.5 text-sm text-muted-foreground">
                <a href="/" class="transition-colors hover:text-brand">Home</a>
                <x-icon name="chevron-right" class="size-3.5 shrink-0" />
                <a href="{{ $listingUrl }}" class="whitespace-nowrap transition-colors hover:text-brand">{{ $job->hub?->name ? $job->hub->name.' jobs' : 'Jobs' }}</a>
                @if ($categoryUrl)
                    <x-icon name="chevron-right" class="size-3.5 shrink-0" />
                    <a href="{{ $categoryUrl }}" class="whitespace-nowrap transition-colors hover:text-brand">{{ $job->category->name }}</a>
                @endif
                <x-icon name="chevron-right" class="size-3.5 shrink-0" />
                <span class="truncate text-foreground">{{ $job->title }}</span>
            </nav>

            @if ($closed)
                <p role="status" class="mt-4 rounded-xl border border-border bg-muted px-4 py-3 text-sm font-medium text-foreground">
                    This vacancy has closed and is no longer accepting applications. Browse similar open jobs below.
                </p>
            @endif

            <div class="mt-6 flex flex-col gap-6 sm:flex-row sm:items-start sm:justify-between">
                <div class="flex items-start gap-4">
                    <x-company-logo :company="$job->company" class="size-16 rounded-2xl" textClass="text-lg" />
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <h1 class="font-display text-2xl font-semibold tracking-tight text-foreground md:text-3xl">{{ $job->title }}</h1>
                            @if ($job->is_featured && ! $closed)
                                <span class="rounded-full bg-lime/15 px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider text-lime-foreground ring-1 ring-lime/40">Featured</span>
                            @endif
                            @if ($hubSlug === 'cruise-ship')
                                <span class="inline-flex items-center gap-1 rounded-full bg-sky-500/15 px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider text-sky-700 ring-1 ring-sky-500/30"><x-icon name="ship" class="size-3" /> Cruise ship</span>
                            @elseif ($hubSlug === 'remote')
                                <span class="inline-flex items-center gap-1 rounded-full bg-indigo-500/15 px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider text-indigo-700 ring-1 ring-indigo-500/30"><x-icon name="globe" class="size-3" /> Remote</span>
                            @endif
                        </div>
                        @if ($company)
                            <p class="mt-1 text-base text-muted-foreground">
                                <a href="{{ route('companies.show', $job->company->slug) }}" class="transition-colors hover:text-brand">{{ $company }}</a>
                            </p>
                        @endif
                        <div class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1.5 text-sm text-muted-foreground">
                            <span class="inline-flex items-center gap-1.5"><x-icon name="map-pin" /> {{ $location }}</span>
                            @if ($job->employment_type)
                                <span class="inline-flex items-center gap-1.5"><x-icon name="briefcase" /> {{ $job->employment_type }}</span>
                            @endif
                            @if ($salary)
                                <span class="inline-flex items-center gap-1.5 font-semibold text-emerald-600"><x-icon name="badge-dollar-sign" /> {{ $salary }}</span>
                            @endif
                        </div>
                    </div>
                </div>

                <div class="flex shrink-0 items-center gap-2">
                    <button type="button" x-data="shareButton(@js($job->title))" @click="share" aria-label="Share job"
                            class="relative inline-flex size-11 items-center justify-center rounded-xl border border-border bg-card text-muted-foreground transition-colors hover:border-brand hover:text-brand">
                        <x-icon name="share-2" class="size-5" />
                        <span x-show="copied" x-cloak class="absolute -bottom-8 whitespace-nowrap rounded-md bg-ink px-2 py-1 text-[11px] font-medium text-white">Link copied</span>
                    </button>
                    @if ($apply->method === 'external')
                        <a href="{{ $apply->url }}" target="_blank" rel="noopener noreferrer nofollow" class="{{ $primary }}">{{ $apply->label() }} <x-icon name="external-link" /></a>
                    @else
                        <a href="#apply" class="{{ $primary }} {{ $closed ? 'pointer-events-none opacity-60' : '' }}" @if ($closed) aria-disabled="true" @endif>{{ $apply->label() }} <x-icon name="arrow-right" /></a>
                    @endif
                </div>
            </div>
        </div>
    </section>

    <div class="mx-auto max-w-7xl px-6 py-10">
        {{-- Ad below the job header. --}}
        <x-ad-slot variant="leaderboard" position="job_top" class="mb-8" />

        <div class="grid grid-cols-1 gap-8 lg:grid-cols-12">
            <div class="min-w-0 lg:col-span-8">
                <div class="rounded-2xl border border-border/70 bg-card p-6 md:p-8">
                    <h2 class="{{ $section }}">Overview</h2>
                    <div class="mt-3">
                        {{-- The flyer picture or PDF notice that came with the vacancy. --}}
                        <x-job-flyer :job="$job" />
                        @if (filled($apply->description))
                            {{-- The description, without the "How to apply" section the apply box prints below.
                                 A long one gets an ad in its middle (two when it is very long):
                                 above a heading where there is one, never inside a sentence. --}}
                            @foreach (\App\Domains\Web\Support\JobBody::parts($apply->description) as $bodyPart)
                                @unless ($loop->first)
                                    <x-ad-slot variant="native" position="job_description" class="my-8" data-test="description-ad" />
                                @endunless
                                <div class="prose-job">{{ $bodyPart }}</div>
                            @endforeach
                        @else
                            <p class="text-sm leading-relaxed text-muted-foreground">The full description was not published with this listing. See how to apply below.</p>
                        @endif
                        @if ($job->tags->isNotEmpty())
                            <div class="mt-4 flex flex-wrap gap-1.5">
                                @foreach ($job->tags as $tag)
                                    <span class="rounded-md bg-secondary px-2.5 py-1 text-xs font-medium text-secondary-foreground">{{ $tag->label }}</span>
                                @endforeach
                            </div>
                        @endif
                    </div>

                    @if ($job->eligibilityLabels->isNotEmpty())
                        <div class="mt-6 border-t border-border/60 pt-6">
                            <h2 class="{{ $section }}">Who can apply</h2>
                            <ul class="mt-3 flex flex-wrap gap-2">
                                @foreach ($job->eligibilityLabels as $label)
                                    <li class="inline-flex items-center gap-1.5 rounded-lg border border-brand/25 bg-brand-soft px-3 py-1.5 text-xs font-semibold text-brand"><x-icon name="shield-check" class="size-3.5" /> {{ $label->label }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    @if ($hubSlug === 'cruise-ship' && ($job->cruise_line || $job->cruise_contract_duration || $job->cruise_certifications))
                        <div class="mt-6 border-t border-border/60 pt-6">
                            <h2 class="{{ $section }}">Cruise contract</h2>
                            <dl class="mt-3 grid gap-3 sm:grid-cols-2">
                                @foreach ([['Cruise line', $job->cruise_line], ['Contract duration', $job->cruise_contract_duration], ['Certifications', implode(', ', (array) $job->cruise_certifications)]] as [$label, $value])
                                    @if (filled($value))
                                        <div><dt class="text-xs text-muted-foreground">{{ $label }}</dt><dd class="text-sm font-semibold text-foreground">{{ $value }}</dd></div>
                                    @endif
                                @endforeach
                            </dl>
                        </div>
                    @endif

                    @if ($hubSlug === 'remote' && ($job->remote_eligibility_label || $job->remote_time_zone))
                        <div class="mt-6 border-t border-border/60 pt-6">
                            <h2 class="{{ $section }}">Remote details</h2>
                            <dl class="mt-3 grid gap-3 sm:grid-cols-2">
                                @foreach ([['Eligibility', $job->remote_eligibility_label], ['Time zone', $job->remote_time_zone], ['Salary currency', $job->remote_salary_currency]] as [$label, $value])
                                    @if (filled($value))
                                        <div><dt class="text-xs text-muted-foreground">{{ $label }}</dt><dd class="text-sm font-semibold text-foreground">{{ $value }}</dd></div>
                                    @endif
                                @endforeach
                            </dl>
                        </div>
                    @endif

                    {{-- Ad above the apply block. --}}
                    <x-ad-slot variant="native" position="job_apply" class="mt-8" data-test="apply-ad" />

                    {{-- Apply block: the route is on the page itself, readable without JavaScript. --}}
                    <div id="apply" class="mt-8 scroll-mt-24 rounded-2xl border border-border/70 bg-surface p-6">
                        <h2 class="font-display text-lg font-semibold text-foreground">{{ $closed ? 'Applications closed' : 'How to apply' }}</h2>
                        <p class="mt-1.5 text-sm text-muted-foreground">{{ $apply->explainer($company) }}</p>

                        @if ($apply->method === 'instructions')
                            {{-- The employer's own instructions, laid out as they wrote them. --}}
                            @if ($apply->html !== '')
                                <div class="prose-job prose-apply mt-4 rounded-xl border border-border/70 bg-card p-5" data-test="apply-instructions">{!! $apply->html !!}</div>
                            @endif
                            @if ($apply->emails || $apply->links || $apply->advertUrl)
                                <div class="mt-4 flex flex-wrap gap-2">
                                    @foreach ($apply->emails as $email)
                                        <a href="mailto:{{ $email }}?subject={{ rawurlencode('Application: '.$job->title) }}" class="inline-flex items-center gap-2 rounded-xl bg-lime px-4 py-2.5 text-sm font-bold text-lime-foreground transition-all hover:brightness-105 active:scale-[0.98]">
                                            <x-icon name="mail" /> Email {{ $email }}
                                        </a>
                                    @endforeach
                                    @foreach ($apply->links as $i => $link)
                                        <a href="{{ $link }}" target="_blank" rel="noopener noreferrer nofollow" class="inline-flex items-center gap-2 rounded-xl border border-border bg-card px-4 py-2.5 text-sm font-semibold text-foreground transition-colors hover:border-brand hover:text-brand">
                                            <x-icon name="external-link" /> {{ count($apply->links) > 1 ? 'Application link '.($i + 1) : 'Open application link' }}
                                        </a>
                                    @endforeach
                                    {{-- No address or link in the instructions (or one the source hides): the advert has it. --}}
                                    @if ($apply->advertUrl)
                                        <a href="{{ $apply->advertUrl }}" target="_blank" rel="noopener noreferrer nofollow" data-test="apply-advert" class="inline-flex items-center gap-2 rounded-xl border border-border bg-card px-4 py-2.5 text-sm font-semibold text-foreground transition-colors hover:border-brand hover:text-brand">
                                            <x-icon name="external-link" /> {{ $apply->advertLabel($job->source_url) }}
                                        </a>
                                    @endif
                                </div>
                            @endif
                        @elseif ($apply->method === 'external')
                            <div class="mt-4">
                                <a href="{{ $apply->url }}" target="_blank" rel="noopener noreferrer nofollow" class="{{ $primary }}">Apply Now <x-icon name="external-link" /></a>
                            </div>
                        @elseif ($apply->method === 'internal')
                            @php $field = 'w-full rounded-xl border border-border bg-background px-4 py-3 text-sm outline-none transition-colors focus:border-brand disabled:opacity-60'; @endphp
                            <div class="mt-4" x-data="applyForm({{ (int) $job->job_post_id }}, {{ Js::from($questions) }})">
                                <button type="button" @click="start()" class="{{ $primary }}">Apply Now <x-icon name="arrow-right" /></button>

                                <div x-show="open" x-cloak @keydown.escape.window="close()" @click.self="close()"
                                     class="fixed inset-0 z-[100] flex items-center justify-center overflow-y-auto bg-ink/60 p-4 backdrop-blur-sm">
                                    <div role="dialog" aria-modal="true" aria-labelledby="apply-dialog-title"
                                         class="animate-fade-up my-8 w-full max-w-lg rounded-2xl border border-border/70 bg-card p-7 shadow-2xl">
                                        <div class="flex items-start justify-between gap-4">
                                            <div>
                                                <h2 id="apply-dialog-title" class="font-display text-2xl font-semibold tracking-tight text-foreground"
                                                    x-text="sent ? 'Application sent' : (isCandidate ? @js('Apply for '.$job->title) : 'Switch to a candidate account')">Apply</h2>
                                                <p x-show="!sent" class="mt-2 text-sm leading-relaxed text-muted-foreground"
                                                   x-text="isCandidate ? @js('Your application goes directly to '.($company ?: 'the employer').', with your name, email, phone number, profile and main CV.') : 'Applications are sent from a candidate account. Sign out, then sign in or register as a job seeker to apply for this role.'"></p>
                                            </div>
                                            <button type="button" @click="close()" aria-label="Close"
                                                    class="flex size-8 shrink-0 items-center justify-center rounded-lg text-muted-foreground transition-colors hover:bg-surface hover:text-foreground">
                                                <x-icon name="x" />
                                            </button>
                                        </div>

                                        <template x-if="sent">
                                            <div>
                                                <div class="mt-5 flex items-start gap-3 rounded-xl border border-brand/25 bg-brand-soft p-4">
                                                    <x-icon name="check" class="mt-0.5 size-5 shrink-0 text-brand" />
                                                    <p class="text-sm leading-relaxed text-foreground">{{ $company ?: 'The employer' }} has your application for {{ $job->title }}. They will be in touch directly if you are shortlisted. <a href="/account/applications" class="font-semibold text-brand hover:underline">Follow it in My account</a>.</p>
                                                </div>
                                                <button type="button" @click="close()" class="{{ $primary }} mt-5 w-full">Done</button>
                                            </div>
                                        </template>

                                        <template x-if="!sent && !isCandidate">
                                            <button type="button" @click="close()" class="{{ $primary }} mt-5 w-full">Close</button>
                                        </template>

                                        <template x-if="!sent && isCandidate">
                                            <form @submit.prevent="submit" class="mt-5 space-y-4">
                                                <div>
                                                    <label for="apply-cover" class="mb-1.5 block text-sm font-semibold text-foreground">Cover note <span class="font-normal text-muted-foreground">(optional)</span></label>
                                                    <textarea id="apply-cover" rows="5" maxlength="5000" :disabled="pending" x-model="coverLetter" placeholder="Why you are a good fit for this role..." class="{{ $field }}"></textarea>
                                                    <p x-show="fields.cover_letter" x-text="fields.cover_letter?.[0]" class="mt-1.5 text-xs text-destructive"></p>
                                                </div>

                                                <template x-for="question in questions" :key="question.id">
                                                    <div>
                                                        <label :for="'apply-q-' + question.id" class="mb-1.5 block text-sm font-semibold text-foreground">
                                                            <span x-text="question.question"></span>
                                                            <span x-show="question.is_required" class="ml-1 text-destructive">*</span>
                                                        </label>
                                                        <template x-if="question.type === 'boolean'">
                                                            <select :id="'apply-q-' + question.id" :required="question.is_required" :disabled="pending" class="{{ $field }}"
                                                                    @change="answers[question.id] = $event.target.value === '' ? '' : $event.target.value === 'yes'">
                                                                <option value="">Select...</option>
                                                                <option value="yes">Yes</option>
                                                                <option value="no">No</option>
                                                            </select>
                                                        </template>
                                                        <template x-if="question.type === 'choice'">
                                                            <select :id="'apply-q-' + question.id" :required="question.is_required" :disabled="pending" x-model="answers[question.id]" class="{{ $field }}">
                                                                <option value="">Select...</option>
                                                                <template x-for="option in question.options" :key="option">
                                                                    <option :value="option" x-text="option"></option>
                                                                </template>
                                                            </select>
                                                        </template>
                                                        <template x-if="question.type !== 'boolean' && question.type !== 'choice'">
                                                            <input type="text" :id="'apply-q-' + question.id" :required="question.is_required" :disabled="pending" x-model="answers[question.id]" class="{{ $field }}">
                                                        </template>
                                                    </div>
                                                </template>

                                                <p x-show="error" x-text="error" role="alert" class="rounded-xl border border-destructive/30 bg-destructive/10 px-4 py-3 text-sm text-destructive"></p>

                                                <button type="submit" :disabled="pending" class="{{ $primary }} w-full disabled:opacity-70">
                                                    <span x-show="pending"><x-icon name="loader-2" class="size-4 animate-spin" /></span>
                                                    <span x-text="pending ? 'Sending...' : 'Send application'">Send application</span>
                                                    <span x-show="!pending"><x-icon name="arrow-right" /></span>
                                                </button>
                                            </form>
                                        </template>
                                    </div>
                                </div>
                            </div>
                        @endif

                        @unless ($closed)
                            <p class="mt-4 text-xs leading-relaxed text-muted-foreground">
                                Applications are handled by the employer. {{ config('seo.site.name') }} never asks for a fee, and no legitimate employer will either.
                            </p>
                        @endunless
                    </div>
                </div>

                <div class="mt-6">
                    <a href="/jobs" class="inline-flex items-center gap-1.5 text-sm font-semibold text-muted-foreground transition-colors hover:text-brand"><x-icon name="arrow-left" /> Back to all jobs</a>
                </div>
            </div>

            <aside class="flex min-w-0 flex-col gap-6 lg:col-span-4">
                <div class="rounded-2xl border border-border/70 bg-card p-6">
                    <h2 class="text-xs font-semibold uppercase tracking-widest text-muted-foreground">Job details</h2>
                    <dl class="mt-4 space-y-4">
                        @foreach ($facts as [$icon, $label, $value])
                            <div class="flex items-start gap-3">
                                <span class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-brand-soft text-brand"><x-icon :name="$icon" /></span>
                                <div class="min-w-0">
                                    <dt class="text-xs text-muted-foreground">{{ $label }}</dt>
                                    <dd class="text-sm font-semibold text-foreground">{{ $value }}</dd>
                                </div>
                            </div>
                        @endforeach
                    </dl>
                    @if ($company)
                        <a href="{{ route('companies.show', $job->company->slug) }}" class="mt-5 inline-flex w-full items-center justify-center gap-1.5 rounded-xl border border-border bg-surface px-4 py-2.5 text-sm font-semibold text-foreground transition-colors hover:border-brand hover:text-brand">
                            <x-icon name="building-2" /> More jobs at {{ $company }}
                        </a>
                    @endif
                </div>

                @unless ($closed)
                    <x-cv-promo />
                @endunless

                <x-ad-slot variant="sidebar" position="job_sidebar" class="!rounded-xl" />
            </aside>
        </div>

        @if ($related->isNotEmpty())
            <section class="mt-12" aria-labelledby="similar-jobs-title">
                <div class="flex items-end justify-between gap-4">
                    <h2 id="similar-jobs-title" class="font-display text-2xl font-semibold tracking-tight text-foreground">Similar {{ $job->category?->name }} jobs</h2>
                    <a href="{{ $categoryUrl ?? $listingUrl }}" class="inline-flex items-center gap-1 text-sm font-semibold text-brand underline-offset-4 hover:underline">View all <x-icon name="arrow-right" /></a>
                </div>
                <div class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($related as $i => $item)
                        <x-job-card :job="$item" :delay="$i * 40" />
                    @endforeach
                </div>
            </section>
        @endif

        {{-- Ad above the footer. --}}
        <x-ad-slot variant="leaderboard" position="job_bottom" class="mt-12" />
    </div>
</div>
@endsection
