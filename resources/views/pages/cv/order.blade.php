@extends('layouts.app')

@push('scripts')
    @vite('resources/js/pages/cv.js')
@endpush

@section('content')
{{-- The order token is in the address; the script reads it and polls the API. --}}
<section class="mx-auto max-w-xl px-6 py-20" x-data="cvOrderStatus">
    <div class="rounded-2xl border border-border bg-card p-8 text-center shadow-card">
        {{-- Checking (also what a visitor without scripts sees) --}}
        <div x-show="state === 'loading'">
            <span class="mx-auto block w-fit text-brand"><x-icon name="loader-2" class="size-10 animate-spin" /></span>
            <h1 class="mt-4 font-display text-2xl font-semibold">Your CV order</h1>
            <p class="mt-2 text-sm text-muted-foreground">Checking your payment...</p>
        </div>

        <div x-show="state === 'missing'" x-cloak>
            <span class="mx-auto block w-fit text-red-500"><x-icon name="x-circle" class="size-12" /></span>
            <h2 class="mt-4 font-display text-2xl font-semibold">Order not found</h2>
            <p class="mt-2 text-sm text-muted-foreground">
                We could not find that order. If you were charged, email us with your payment details
                @if (config('site.contact_email'))
                    at <a href="mailto:{{ config('site.contact_email') }}" class="font-semibold text-brand underline-offset-4 hover:underline">{{ config('site.contact_email') }}</a>
                @endif.
            </p>
        </div>

        <div x-show="state === 'paid'" x-cloak>
            <span class="mx-auto block w-fit text-emerald-600"><x-icon name="check-circle-2" class="size-12" /></span>
            <h2 class="mt-4 font-display text-2xl font-semibold">Payment received</h2>
            <p class="mt-2 text-sm text-muted-foreground">
                Thank you. Your <span x-text="order?.package"></span> CV package (<span x-text="money"></span>) is paid.
                A writer will email you within one working day to collect your details.
            </p>
            <a href="/jobs" class="mt-6 inline-flex items-center gap-2 rounded-xl border border-border px-5 py-2.5 text-sm font-semibold transition-colors hover:border-brand hover:text-brand">
                Browse live jobs <x-icon name="arrow-right" />
            </a>
        </div>

        <div x-show="state === 'failed'" x-cloak>
            <span class="mx-auto block w-fit text-red-500"><x-icon name="x-circle" class="size-12" /></span>
            <h2 class="mt-4 font-display text-2xl font-semibold">Payment not completed</h2>
            <p class="mt-2 text-sm text-muted-foreground">
                The payment was cancelled or declined, and you have not been charged. You can try again whenever you are ready.
            </p>
            <a href="/cv#start" class="mt-6 inline-flex rounded-xl bg-brand px-6 py-3 text-sm font-bold text-white hover:brightness-110">Try again</a>
        </div>

        <div x-show="state === 'pending'" x-cloak>
            <span class="mx-auto block w-fit text-brand"><x-icon name="clock" class="size-12" /></span>
            <h2 class="mt-4 font-display text-2xl font-semibold">Waiting for your payment</h2>
            <p class="mt-2 text-[15px] font-semibold text-foreground" x-text="prompt.lead"></p>
            <p class="mt-2 text-sm text-muted-foreground" x-text="prompt.detail"></p>
            <p class="mt-4 text-sm font-semibold"><span class="capitalize" x-text="order?.package"></span> package: <span x-text="money"></span></p>
            <button type="button" @click="check()" :disabled="checking"
                    class="mt-6 inline-flex items-center gap-2 rounded-xl border border-border px-5 py-2.5 text-sm font-semibold transition-colors hover:border-brand hover:text-brand disabled:opacity-60">
                <span :class="checking && 'animate-spin'"><x-icon name="refresh-cw" /></span> I have paid, check now
            </button>
        </div>
    </div>
</section>
@endsection
