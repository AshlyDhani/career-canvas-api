{{--
    The job alerts popup. One copy per page, in the layout, on the pages people
    read (jobs, companies, categories, articles), and only while an admin has
    it switched on (People, Newsletter).

    It opens once the visitor has been on the page a while or has scrolled down
    it, never straight on arrival, and never over another dialog. Showing it
    sets the cookie "jz_alert_prompt", so it does not come back on every page:
    see alertPrompt in resources/js/app.js and the Cookie Policy page.

    The form only takes the address or number. The choices (job type, fields,
    cities, how often) are made in the alerts dialog it hands over to.
--}}
@php
    // A job, category or hub page offers alerts for what the visitor is reading.
    [$promptHub, $promptCategory] = request()->attributes->get('promotions.context', [null, null]);
    $promptCategoryName = $promptCategory ? $site->categories()->firstWhere('slug', $promptCategory)?->name : null;
    $promptPreset = array_filter([
        'hubs' => $promptHub ? [$promptHub] : null,
        'categories' => $promptCategoryName ? [$promptCategory] : null,
    ]);
    $promptDays = app(\App\Domains\Shared\Services\AlertSettings::class)->popupDays();
    $promptTab = 'inline-flex flex-1 items-center justify-center gap-2 rounded-lg px-3 py-2 text-sm font-semibold transition-all';
@endphp
<div x-data="alertPrompt(@js((object) $promptPreset), {{ $promptDays }})" x-show="open" x-cloak data-test="alert-prompt"
     @keydown.escape.window="open && dismiss()" @click.self="dismiss()"
     class="fixed inset-0 z-[90] flex items-end justify-center bg-ink/55 backdrop-blur-[3px] sm:items-center sm:p-4">
    <div role="dialog" aria-modal="true" aria-labelledby="alert-prompt-title" aria-describedby="alert-prompt-text" tabindex="-1" x-ref="panel"
         class="animate-fade-up relative w-full max-w-md overflow-hidden rounded-t-3xl bg-card shadow-2xl outline-none sm:rounded-3xl">

        <div class="relative overflow-hidden bg-ink px-6 pb-5 pt-6 text-white sm:pb-6 sm:pt-7">
            <div class="pointer-events-none absolute -right-16 -top-24 size-56 rounded-full bg-lime/25 blur-3xl" aria-hidden="true"></div>
            <div class="pointer-events-none absolute -bottom-20 -left-12 size-48 rounded-full bg-[#1a4a8a]/50 blur-3xl" aria-hidden="true"></div>

            <button type="button" @click="dismiss()" aria-label="Close"
                    class="absolute right-3 top-3 flex size-9 items-center justify-center rounded-full text-white/60 transition-colors hover:bg-white/10 hover:text-white">
                <x-icon name="x" class="size-5" />
            </button>

            <div class="relative flex items-center gap-3">
                <span class="flex size-12 shrink-0 items-center justify-center rounded-2xl bg-lime text-lime-foreground shadow-lg"><x-icon name="bell" class="size-6" /></span>
                <span class="rounded-full bg-white/10 px-2.5 py-1 text-[11px] font-semibold uppercase tracking-[0.16em] text-lime ring-1 ring-white/15">Free job alerts</span>
            </div>
            <h2 id="alert-prompt-title" class="relative mt-4 font-display text-2xl font-semibold leading-tight tracking-tight">
                @if ($promptCategoryName)
                    New {{ $promptCategoryName }} jobs, sent to you
                @else
                    New jobs that fit you, sent to you
                @endif
            </h2>
            <p id="alert-prompt-text" class="relative mt-2 text-sm leading-relaxed text-white/65">
                Stop checking back. Choose your field and city, and we send the new vacancies that match.
            </p>
        </div>

        <div class="px-6 pb-4 pt-4 sm:pb-5 sm:pt-5">
            {{-- The three points are left out on a phone, where the box should stay small. --}}
            <ul class="hidden gap-2 text-sm text-foreground sm:grid">
                @foreach (['Only the fields and cities you choose', 'Every day or once a week', 'Stop with one tap, any time'] as $point)
                    <li class="flex items-center gap-2.5">
                        <span class="flex size-5 shrink-0 items-center justify-center rounded-full bg-brand-soft text-brand"><x-icon name="check" class="size-3.5" /></span>
                        {{ $point }}
                    </li>
                @endforeach
            </ul>

            <form @submit.prevent="submit" novalidate class="sm:mt-5" aria-label="Get job alerts">
                <div class="flex rounded-xl border border-border bg-surface p-1" role="group" aria-label="How should we reach you?">
                    <button type="button" @click="setChannel('email')" :aria-pressed="channel === 'email'" aria-pressed="true"
                            :class="channel === 'email' ? 'bg-card text-foreground shadow-sm ring-1 ring-border/60' : 'text-muted-foreground hover:text-foreground'"
                            class="{{ $promptTab }}">
                        <x-icon name="mail" /> Email
                    </button>
                    <button type="button" @click="setChannel('whatsapp')" :aria-pressed="channel === 'whatsapp'" aria-pressed="false"
                            :class="channel === 'whatsapp' ? 'bg-card text-foreground shadow-sm ring-1 ring-border/60' : 'text-muted-foreground hover:text-foreground'"
                            class="{{ $promptTab }}">
                        <x-whatsapp-icon class="size-4 text-[#25d366]" /> WhatsApp
                    </button>
                </div>

                <div class="mt-3 flex flex-col gap-2 sm:flex-row">
                    <label for="alert-prompt-contact" class="sr-only" x-text="channel === 'email' ? 'Email address' : 'WhatsApp number'">Email address</label>
                    <input id="alert-prompt-contact" x-model="value" type="email" :type="channel === 'email' ? 'email' : 'tel'"
                           :autocomplete="channel === 'email' ? 'email' : 'tel'" autocomplete="email"
                           placeholder="you@example.com" :placeholder="channel === 'email' ? 'you@example.com' : '+263 77 123 4567'"
                           class="w-full min-w-0 flex-1 rounded-xl border border-border bg-background px-4 py-3 text-sm outline-none transition-colors focus:border-brand">
                    <button type="submit" class="inline-flex shrink-0 items-center justify-center gap-2 rounded-xl bg-lime px-5 py-3 text-sm font-bold text-lime-foreground shadow-lg transition-all hover:brightness-105 active:scale-[0.98]">
                        Get alerts <x-icon name="arrow-right" />
                    </button>
                </div>
                <p x-show="error" x-cloak x-text="error" role="alert" class="mt-2 text-xs text-destructive"></p>
            </form>

            <button type="button" @click="dismiss()" class="mt-2 w-full rounded-lg py-2 text-center text-sm font-medium text-muted-foreground transition-colors hover:text-foreground">
                No thanks
            </button>
        </div>
    </div>
</div>
