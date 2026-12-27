@extends('layouts.app')

{{-- One booking, followed from payment to the end of its run. The token is in the address; the script reads it and asks the API. --}}
@push('scripts')
    @vite('resources/js/pages/booking.js')
@endpush

@php
    use App\Domains\Web\Support\FormUi;

    $contactEmail = config('site.contact_email');
    $stages = ['Booked', 'Paid', 'Approved', 'Live'];
@endphp

@section('content')
<section class="bg-surface py-16 sm:py-20" x-data="partnerBookingStatus({{ Js::from($methods) }})">
    <div class="mx-auto max-w-2xl px-6">
        <div class="overflow-hidden rounded-2xl border border-border/70 bg-card shadow-card">
            {{-- Checking (also what a visitor without scripts sees) --}}
            <div x-show="state === 'loading'" class="p-10 text-center">
                <span class="mx-auto block w-fit text-brand"><x-icon name="loader-2" class="size-10 animate-spin" /></span>
                <h1 class="mt-4 font-display text-2xl font-semibold tracking-tight text-foreground">Your booking</h1>
                <p class="mt-2 text-sm text-muted-foreground">Checking where it stands...</p>
            </div>

            <div x-show="state === 'missing'" x-cloak class="p-10 text-center">
                <span class="mx-auto block w-fit text-destructive"><x-icon name="x-circle" class="size-12" /></span>
                <h2 class="mt-4 font-display text-2xl font-semibold tracking-tight text-foreground">Booking not found</h2>
                <p class="mt-2 text-sm text-muted-foreground">
                    We could not find that booking. If you paid for it, email us with your payment details
                    @if ($contactEmail)
                        at <a href="mailto:{{ $contactEmail }}" class="font-semibold text-brand underline-offset-4 hover:underline">{{ $contactEmail }}</a>
                    @endif.
                </p>
                <a href="/advertise" class="{{ FormUi::SECONDARY }} mt-6">Back to advertising</a>
            </div>

            <template x-if="booking">
                <div>
                    {{-- What was booked --}}
                    <div class="flex flex-wrap items-start justify-between gap-4 border-b border-border/60 p-6 sm:p-8">
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-widest text-muted-foreground">Booking <span x-text="booking.reference"></span></p>
                            <h1 class="mt-1 font-display text-2xl font-semibold tracking-tight text-foreground"><span x-text="booking.package"></span>, <span x-text="booking.days"></span> days</h1>
                        </div>
                        <div class="text-right">
                            <p class="font-display text-2xl font-semibold tracking-tight text-foreground" x-text="booking.money"></p>
                            <p class="mt-1 text-xs font-semibold text-muted-foreground" x-text="booking.state_label"></p>
                        </div>
                    </div>

                    {{-- How far along it is --}}
                    <ol x-show="state !== 'cancelled'" class="grid grid-cols-4 gap-2 border-b border-border/60 px-6 py-5 sm:px-8">
                        @foreach ($stages as $i => $stage)
                            <li class="flex flex-col items-center gap-2 text-center">
                                <span class="flex size-7 items-center justify-center rounded-full text-xs font-bold"
                                      :class="reached >= {{ $i + 1 }} ? 'bg-lime text-lime-foreground' : 'bg-surface text-muted-foreground'">
                                    <span x-show="reached < {{ $i + 1 }}">{{ $i + 1 }}</span>
                                    <span x-show="reached >= {{ $i + 1 }}"><x-icon name="check" class="size-3.5 stroke-3" /></span>
                                </span>
                                <span class="text-xs font-semibold" :class="reached >= {{ $i + 1 }} ? 'text-foreground' : 'text-muted-foreground'">{{ $stage }}</span>
                            </li>
                        @endforeach
                    </ol>

                    <div class="p-6 sm:p-8">
                        <p x-show="notice" x-text="notice" role="alert" class="mb-6 rounded-xl border border-destructive/30 bg-destructive/5 px-4 py-3 text-sm font-medium text-destructive"></p>

                        {{-- Waiting for a Paynow payment --}}
                        <div x-show="waiting" class="text-center">
                            <span class="mx-auto block w-fit text-brand"><x-icon name="clock" class="size-12" /></span>
                            <h2 class="mt-4 font-display text-xl font-semibold tracking-tight text-foreground">Waiting for your payment</h2>
                            <p class="mx-auto mt-2 max-w-md text-[15px] font-semibold text-foreground" x-text="prompt.lead"></p>
                            <p class="mx-auto mt-2 max-w-md text-sm text-muted-foreground" x-text="prompt.detail"></p>
                            <button type="button" @click="tick()" :disabled="checking" class="{{ FormUi::SECONDARY }} mt-6">
                                <span :class="checking && 'animate-spin'"><x-icon name="refresh-cw" /></span> I have paid, check now
                            </button>
                        </div>

                        {{-- A payment that did not go through --}}
                        <div x-show="failed" class="text-center">
                            <span class="mx-auto block w-fit text-destructive"><x-icon name="x-circle" class="size-12" /></span>
                            <h2 class="mt-4 font-display text-xl font-semibold tracking-tight text-foreground">Payment not completed</h2>
                            <p class="mx-auto mt-2 max-w-md text-sm text-muted-foreground">The payment was cancelled or declined, and you have not been charged. Your booking and artwork are saved: pay below whenever you are ready.</p>
                        </div>

                        {{-- Bank transfer --}}
                        <div x-show="byTransfer">
                            <div class="flex items-start gap-3">
                                <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-ink text-lime"><x-icon name="landmark" class="size-5" /></span>
                                <div>
                                    <h2 class="font-display text-xl font-semibold tracking-tight text-foreground">Pay by bank transfer</h2>
                                    <p class="mt-1 text-sm text-muted-foreground">Transfer <span class="font-semibold text-foreground" x-text="booking.money"></span> and use <span class="font-semibold text-foreground" x-text="booking.reference"></span> as the payment reference. Your booking is held while you do.</p>
                                </div>
                            </div>
                            <template x-if="booking.transfer_details">
                                <pre class="mt-5 whitespace-pre-wrap rounded-xl border border-border bg-surface p-4 font-sans text-sm leading-relaxed text-foreground" x-text="booking.transfer_details"></pre>
                            </template>
                            <template x-if="!booking.transfer_details">
                                <p class="mt-5 rounded-xl border border-border bg-surface p-4 text-sm text-muted-foreground">We are emailing you an invoice with our bank details. It usually arrives within a few working hours.</p>
                            </template>
                            <p class="mt-4 text-xs text-muted-foreground">
                                Once you have paid, send the proof of payment
                                @if ($contactEmail)
                                    to <a href="mailto:{{ $contactEmail }}" class="font-semibold text-brand underline-offset-4 hover:underline">{{ $contactEmail }}</a>
                                @endif
                                and we mark the booking as paid.
                            </p>
                        </div>

                        {{-- Pay again, or pay another way --}}
                        <div x-show="state === 'awaiting_payment' && booking.can_pay && (booking.online || !byTransfer)" class="mt-8 border-t border-border/60 pt-6" x-data="{ open: false }" x-effect="if (failed) open = true">
                            <button type="button" x-show="!open" @click="open = true" class="text-sm font-semibold text-brand underline-offset-4 hover:underline"
                                    x-text="byTransfer ? 'Pay online instead' : 'Pay another way'"></button>

                            <form x-show="open" x-cloak @submit.prevent="pay()" class="space-y-5">
                                <fieldset>
                                    <legend class="mb-2 block text-sm font-semibold text-foreground">Pay with</legend>
                                    <div class="grid gap-2.5 sm:grid-cols-2">
                                        <template x-for="option in options" :key="option.value">
                                            <label class="flex cursor-pointer items-center gap-3 rounded-xl border bg-background px-4 py-3 transition"
                                                   :class="method === option.value ? 'border-brand ring-4 ring-brand/10' : 'border-border hover:border-foreground/25'">
                                                <input type="radio" name="pay-method" :value="option.value" x-model="method" class="size-4 accent-[var(--color-brand)]">
                                                <span class="text-sm font-semibold text-foreground" x-text="option.label"></span>
                                            </label>
                                        </template>
                                    </div>
                                </fieldset>

                                <div x-show="mobile">
                                    <label for="status-pay-phone" class="mb-1.5 block text-sm font-semibold text-foreground">Mobile money number to charge</label>
                                    <input id="status-pay-phone" type="tel" x-model="payPhone" maxlength="32" placeholder="0771234567" autocomplete="tel" class="{{ FormUi::INPUT }} sm:max-w-xs">
                                </div>

                                <p x-show="payError" x-text="payError" role="alert" class="rounded-xl border border-destructive/30 bg-destructive/5 px-4 py-3 text-sm font-medium text-destructive"></p>

                                <button type="submit" :disabled="paying || !method" class="{{ FormUi::PRIMARY }} px-6 py-3">
                                    <span x-show="paying"><x-icon name="loader-2" class="animate-spin" /></span>
                                    <span x-text="paying ? 'Starting payment...' : (method === 'transfer' ? 'Switch to bank transfer' : 'Pay ' + booking.money)"></span>
                                </button>
                            </form>
                        </div>

                        {{-- Paid, being checked --}}
                        <div x-show="state === 'in_review'" class="text-center">
                            <span class="mx-auto block w-fit text-emerald-600"><x-icon name="check-circle-2" class="size-12" /></span>
                            <h2 class="mt-4 font-display text-xl font-semibold tracking-tight text-foreground">Payment received. We are checking your advert</h2>
                            <p class="mx-auto mt-2 max-w-md text-sm text-muted-foreground">
                                Thank you. A person checks every advert against our rules, which takes one working day at most. We email you the moment it goes live,
                                <span x-text="booking.requested_start ? 'and it will start on ' + booking.requested_start + ' as you asked.' : 'and your ' + booking.days + ' days start counting from then.'"></span>
                            </p>
                        </div>

                        {{-- Sent back for changes --}}
                        <div x-show="state === 'changes_needed'">
                            <div class="flex items-start gap-3">
                                <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-amber-100 text-amber-700"><x-icon name="alert-triangle" class="size-5" /></span>
                                <div>
                                    <h2 class="font-display text-xl font-semibold tracking-tight text-foreground">Your advert needs a change</h2>
                                    <p class="mt-1 text-sm text-muted-foreground">Your booking and payment are kept. Upload the new version from your dashboard and we check it again.</p>
                                </div>
                            </div>
                            <template x-if="booking.review_note">
                                <blockquote class="mt-5 whitespace-pre-wrap rounded-xl border border-border bg-surface p-4 text-sm leading-relaxed text-foreground" x-text="booking.review_note"></blockquote>
                            </template>
                        </div>

                        {{-- Approved, starts later --}}
                        <div x-show="state === 'scheduled'" class="text-center">
                            <span class="mx-auto block w-fit text-brand"><x-icon name="calendar" class="size-12" /></span>
                            <h2 class="mt-4 font-display text-xl font-semibold tracking-tight text-foreground">Approved and scheduled</h2>
                            <p class="mx-auto mt-2 max-w-md text-sm text-muted-foreground">Your advert starts on <span class="font-semibold text-foreground" x-text="booking.starts_at"></span> and runs until <span class="font-semibold text-foreground" x-text="booking.ends_at"></span>.</p>
                        </div>

                        {{-- Running --}}
                        <div x-show="state === 'live'" class="text-center">
                            <span class="mx-auto block w-fit text-emerald-600"><x-icon name="check-circle-2" class="size-12" /></span>
                            <h2 class="mt-4 font-display text-xl font-semibold tracking-tight text-foreground">Your advert is live</h2>
                            <p class="mx-auto mt-2 max-w-md text-sm text-muted-foreground">It has been showing since <span class="font-semibold text-foreground" x-text="booking.starts_at"></span> and runs until <span class="font-semibold text-foreground" x-text="booking.ends_at"></span>. Your dashboard has the figures for every day.</p>
                        </div>

                        {{-- Finished --}}
                        <div x-show="state === 'ended'" class="text-center">
                            <span class="mx-auto block w-fit text-muted-foreground"><x-icon name="bar-chart-3" class="size-12" /></span>
                            <h2 class="mt-4 font-display text-xl font-semibold tracking-tight text-foreground">This run has ended</h2>
                            <p class="mx-auto mt-2 max-w-md text-sm text-muted-foreground">It ran from <span x-text="booking.starts_at"></span> to <span x-text="booking.ends_at"></span>. The full report is in your dashboard, ready to download.</p>
                            <a href="/advertise#packages" class="{{ FormUi::SECONDARY }} mt-6">Book another run <x-icon name="arrow-right" /></a>
                        </div>

                        <div x-show="state === 'cancelled'" class="text-center">
                            <span class="mx-auto block w-fit text-muted-foreground"><x-icon name="x-circle" class="size-12" /></span>
                            <h2 class="mt-4 font-display text-xl font-semibold tracking-tight text-foreground">This booking was cancelled</h2>
                            <p class="mx-auto mt-2 max-w-md text-sm text-muted-foreground">
                                It is not showing on the site. If you did not expect this, contact us
                                @if ($contactEmail)
                                    at <a href="mailto:{{ $contactEmail }}" class="font-semibold text-brand underline-offset-4 hover:underline">{{ $contactEmail }}</a>
                                @endif.
                            </p>
                        </div>
                    </div>

                    {{-- The dashboard --}}
                    <div class="flex flex-wrap items-center justify-between gap-4 border-t border-border/60 bg-surface px-6 py-5 sm:px-8">
                        <p class="text-sm text-muted-foreground">Figures, reports and artwork changes are in your dashboard.</p>
                        <a href="/advertiser" class="inline-flex items-center justify-center gap-2 rounded-xl bg-ink px-5 py-2.5 text-sm font-semibold text-white transition hover:brightness-125 active:scale-[0.98]">
                            <x-icon name="layout-dashboard" /> Open my dashboard
                        </a>
                    </div>
                </div>
            </template>
        </div>

        <p class="mt-6 text-center text-xs text-muted-foreground">Keep this page's address: it always shows where this booking stands.</p>
    </div>
</section>
@endsection
