{{--
    Job alert preferences. One copy per page, in the layout. Open it from
    anywhere with $dispatch('open-alerts', { channel, contact, hubs, categories, locations }).
    Nothing selected in a group means "everything" for that group.
--}}
@php
    $alertHubs = $site->hubs();
    $alertCategories = $site->categories()->sortByDesc('jobs_count')->values();
    // Real towns only: catch-all places such as "Zimbabwe" or "Multiple Locations" are not a choice.
    $alertCities = $site->locations()->reject(fn ($place) => preg_match('/zimbabwe|national|remote|multiple|various|nationwide/i', $place->name))->take(14);
    $chip = 'inline-flex items-center gap-1.5 rounded-full border px-3.5 py-2 text-sm font-medium transition-all active:scale-[0.97]';
    $chipOn = 'border-brand bg-brand text-brand-foreground shadow-sm';
    $chipOff = 'border-border bg-background text-foreground hover:border-brand/50';
    $hubIcons = ['zimbabwe' => 'flag', 'cruise-ship' => 'ship', 'remote' => 'globe'];
    // Until the WhatsApp sender is configured, numbers are only stored, and the confirmation says so.
    $whatsappLive = collect(['token', 'phone_number_id', 'template'])->every(fn ($key) => filled(config('services.whatsapp.'.$key)));
    // The WhatsApp Channel an admin linked (People, Newsletter). A site cannot follow it for someone: they tap through.
    $whatsappChannel = app(\App\Domains\Shared\Services\AlertSettings::class)->whatsappChannelUrl();
@endphp
<div x-data="alertDialog" x-show="open" x-cloak @open-alerts.window="show($event.detail || {})" @keydown.escape.window="open && close()"
     class="fixed inset-0 z-[100] flex items-end justify-center bg-ink/60 backdrop-blur-sm sm:items-center sm:p-4" @click.self="close()">
    <div role="dialog" aria-modal="true" aria-labelledby="alert-dialog-title"
         class="animate-fade-up flex max-h-[92dvh] w-full max-w-2xl flex-col overflow-hidden rounded-t-3xl border border-border/70 bg-card shadow-2xl sm:rounded-3xl">

        <div class="flex items-start justify-between gap-4 border-b border-border/60 px-6 py-5">
            <div class="flex items-start gap-3.5">
                <span class="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-ink text-lime"><x-icon name="bell" class="size-5" /></span>
                <div>
                    <h2 id="alert-dialog-title" class="font-display text-xl font-semibold tracking-tight text-foreground sm:text-2xl">Tailor your job alerts</h2>
                    <p class="mt-0.5 text-sm text-muted-foreground">Choose what you are looking for and we only send jobs that fit.</p>
                </div>
            </div>
            <button type="button" @click="close()" aria-label="Close"
                    class="flex size-8 shrink-0 items-center justify-center rounded-lg text-muted-foreground transition-colors hover:bg-surface hover:text-foreground">
                <x-icon name="x" />
            </button>
        </div>

        {{-- Confirmation --}}
        <div x-show="sent" class="px-6 py-12 text-center">
            <span class="mx-auto flex size-14 items-center justify-center rounded-full bg-emerald-100 text-emerald-700"><x-icon name="check" class="size-7" /></span>
            <h3 class="mt-5 font-display text-2xl font-semibold tracking-tight text-foreground"
                x-text="channel === 'whatsapp' && !@js($whatsappLive) ? 'You are on the WhatsApp list' : 'Your alerts are on'">Your alerts are on</h3>
            <p x-show="channel === 'whatsapp' && !@js($whatsappLive)" class="mx-auto mt-2 max-w-md text-sm leading-relaxed text-muted-foreground">
                We have saved <span class="font-semibold text-foreground" x-text="contact"></span> with your choices. WhatsApp alerts are starting soon and you will be among the first to get them.
            </p>
            <p x-show="!(channel === 'whatsapp' && !@js($whatsappLive))" class="mx-auto mt-2 max-w-md text-sm leading-relaxed text-muted-foreground">
                We will send matching jobs to <span class="break-all font-semibold text-foreground" x-text="contact"></span>
                <span x-text="channel === 'email' ? 'by email' : 'on WhatsApp'"></span>, <span x-text="frequency === 'daily' ? 'every day there is something new' : 'once a week'"></span>.
                Every message carries a link to change or stop your alerts.
            </p>
            @if ($whatsappChannel)
                <div class="mx-auto mt-6 max-w-md rounded-2xl border border-border bg-surface px-5 py-4 text-left sm:flex sm:items-center sm:justify-between gap-4">
                    <div>
                        <p class="text-sm font-semibold text-foreground">Follow our WhatsApp channel</p>
                        <p class="mt-1 text-sm leading-relaxed text-muted-foreground">New vacancies as they are posted. Your number stays private.</p>
                    </div>
                    <a href="{{ $whatsappChannel }}" target="_blank" rel="noopener"
                       class="mt-3 inline-flex shrink-0 items-center gap-2 rounded-xl px-4 text-sm font-semibold text-white transition-all hover:brightness-110"
                       style="background-color:#1faa53; padding-top:0.625rem; padding-bottom:0.625rem;">
                        <x-whatsapp-icon class="size-4" /> Follow
                    </a>
                </div>
            @endif
            <button type="button" @click="close()" class="mt-7 inline-flex items-center justify-center rounded-xl bg-ink px-7 py-3 text-sm font-semibold text-white transition-all hover:brightness-125 active:scale-[0.98]">Done</button>
        </div>

        <form x-show="!sent" @submit.prevent="submit" class="flex min-h-0 flex-1 flex-col" novalidate>
            <div class="min-h-0 flex-1 space-y-7 overflow-y-auto px-6 py-6">

                <fieldset>
                    <legend class="text-sm font-semibold text-foreground">Send my alerts by</legend>
                    <div class="mt-3 flex flex-col gap-3 sm:flex-row">
                        <div class="inline-flex shrink-0 self-start rounded-xl border border-border bg-surface p-1" role="group" aria-label="Alert channel">
                            <button type="button" @click="channel = 'email'; error = ''" :aria-pressed="channel === 'email'"
                                    :class="channel === 'email' ? 'bg-card text-foreground shadow-sm ring-1 ring-border/60' : 'text-muted-foreground hover:text-foreground'"
                                    class="inline-flex items-center gap-2 rounded-lg px-3.5 py-2 text-sm font-semibold transition-all">
                                <x-icon name="mail" /> Email
                            </button>
                            <button type="button" @click="channel = 'whatsapp'; error = ''" :aria-pressed="channel === 'whatsapp'"
                                    :class="channel === 'whatsapp' ? 'bg-card text-foreground shadow-sm ring-1 ring-border/60' : 'text-muted-foreground hover:text-foreground'"
                                    class="inline-flex items-center gap-2 rounded-lg px-3.5 py-2 text-sm font-semibold transition-all">
                                <x-whatsapp-icon class="size-4 text-[#25d366]" /> WhatsApp
                            </button>
                        </div>
                        <div class="min-w-0 flex-1">
                            <label for="alert-contact" class="sr-only" x-text="channel === 'email' ? 'Email address' : 'WhatsApp number'">Email address</label>
                            <input id="alert-contact" x-model="contact" :type="channel === 'email' ? 'email' : 'tel'" :autocomplete="channel === 'email' ? 'email' : 'tel'"
                                   :placeholder="channel === 'email' ? 'you@example.com' : '+263 77 123 4567'" :disabled="pending"
                                   class="w-full rounded-xl border border-border bg-background px-4 py-2.5 text-sm outline-none transition-colors focus:border-brand disabled:opacity-60">
                        </div>
                    </div>
                </fieldset>

                <fieldset>
                    <legend class="text-sm font-semibold text-foreground">Where do you want to work?</legend>
                    <div class="mt-3 flex flex-wrap gap-2">
                        @foreach ($alertHubs as $hub)
                            <button type="button" @click="toggle('hubs', '{{ $hub->slug }}')" :aria-pressed="has('hubs', '{{ $hub->slug }}')"
                                    :class="has('hubs', '{{ $hub->slug }}') ? '{{ $chipOn }}' : '{{ $chipOff }}'" class="{{ $chip }}">
                                <x-icon :name="$hubIcons[$hub->slug] ?? 'layout-grid'" /> {{ $hub->name }}
                            </button>
                        @endforeach
                    </div>
                </fieldset>

                <fieldset>
                    <div class="flex items-baseline justify-between gap-3">
                        <legend class="text-sm font-semibold text-foreground">Which fields interest you?</legend>
                        <span class="text-xs text-muted-foreground" x-text="categories.length ? categories.length + ' selected' : 'All fields'">All fields</span>
                    </div>
                    <div class="mt-3 flex flex-wrap gap-2">
                        @foreach ($alertCategories as $i => $category)
                            <button type="button" @click="toggle('categories', '{{ $category->slug }}')" :aria-pressed="has('categories', '{{ $category->slug }}')"
                                    :class="has('categories', '{{ $category->slug }}') ? '{{ $chipOn }}' : '{{ $chipOff }}'" class="{{ $chip }}"
                                    @if ($i >= 10) x-show="showAllCategories || has('categories', '{{ $category->slug }}')" x-cloak @endif>
                                {{ $category->name }}
                            </button>
                        @endforeach
                        @if ($alertCategories->count() > 10)
                            <button type="button" x-show="!showAllCategories" @click="showAllCategories = true"
                                    class="inline-flex items-center gap-1.5 rounded-full border border-dashed border-border px-3.5 py-2 text-sm font-semibold text-brand transition-colors hover:border-brand">
                                <x-icon name="plus" /> {{ $alertCategories->count() - 10 }} more
                            </button>
                        @endif
                    </div>
                </fieldset>

                @if ($alertCities->isNotEmpty())
                    <fieldset x-show="wantsLocal">
                        <div class="flex items-baseline justify-between gap-3">
                            <legend class="text-sm font-semibold text-foreground">Which cities?</legend>
                            <span class="text-xs text-muted-foreground" x-text="locations.length ? locations.length + ' selected' : 'Anywhere in Zimbabwe'">Anywhere in Zimbabwe</span>
                        </div>
                        <div class="mt-3 flex flex-wrap gap-2">
                            @foreach ($alertCities as $city)
                                <button type="button" @click="toggle('locations', '{{ $city->slug }}')" :aria-pressed="has('locations', '{{ $city->slug }}')"
                                        :class="has('locations', '{{ $city->slug }}') ? '{{ $chipOn }}' : '{{ $chipOff }}'" class="{{ $chip }}">
                                    {{ $city->name }}
                                </button>
                            @endforeach
                        </div>
                    </fieldset>
                @endif

                <fieldset>
                    <legend class="text-sm font-semibold text-foreground">How often?</legend>
                    <div class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2">
                        @foreach ([['daily', 'Daily', 'Every morning there is a new match', 'zap'], ['weekly', 'Weekly', 'One round-up of the week\'s matches', 'calendar']] as [$value, $label, $hint, $icon])
                            {{--
                                "relative" keeps the unseen radio inside its label. Without it the radio is
                                placed against the whole dialog, far below the part on screen, and choosing
                                it makes the browser scroll the dialog to it: the form slides up and out,
                                leaving a blank panel.
                            --}}
                            <label class="relative flex cursor-pointer items-center gap-3 rounded-2xl border p-4 transition-all"
                                   :class="frequency === '{{ $value }}' ? 'border-brand bg-brand-soft ring-1 ring-brand/30' : 'border-border hover:border-brand/40'">
                                <input type="radio" name="alert-frequency" value="{{ $value }}" x-model="frequency" class="sr-only">
                                <span class="flex size-9 shrink-0 items-center justify-center rounded-xl transition-colors"
                                      :class="frequency === '{{ $value }}' ? 'bg-brand text-brand-foreground' : 'bg-surface text-muted-foreground'"><x-icon :name="$icon" /></span>
                                <span class="min-w-0">
                                    <span class="block text-sm font-semibold text-foreground">{{ $label }}</span>
                                    <span class="block text-xs text-muted-foreground">{{ $hint }}</span>
                                </span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>
            </div>

            <div class="border-t border-border/60 bg-surface/60 px-6 py-4">
                <p x-show="error" x-cloak x-text="error" role="alert" class="mb-3 rounded-lg border border-destructive/30 bg-destructive/5 px-3 py-2 text-sm text-destructive"></p>
                <div class="flex flex-col-reverse items-stretch gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <p class="text-xs leading-relaxed text-muted-foreground">Free. Change or stop your alerts at any time.</p>
                    <button type="submit" :disabled="pending"
                            class="inline-flex shrink-0 items-center justify-center gap-2 rounded-xl bg-lime px-7 py-3 text-sm font-bold text-lime-foreground shadow-lg transition-all hover:brightness-105 active:scale-[0.98] disabled:opacity-60">
                        <span x-text="pending ? 'Saving...' : 'Start my alerts'">Start my alerts</span>
                        <x-icon name="arrow-right" />
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>
