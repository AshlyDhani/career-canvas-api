@extends('layouts.app', ['seo' => ['meta' => ['title' => 'Page not found | '.config('seo.site.name'), 'robots' => 'noindex, follow']]])

@section('content')
<div class="flex min-h-[60vh] items-center justify-center bg-background px-4 py-20">
    <div class="max-w-md text-center">
        <p class="font-display text-7xl font-bold text-foreground">404</p>
        <h1 class="mt-4 text-xl font-semibold text-foreground">Page not found</h1>
        <p class="mt-2 text-sm text-muted-foreground">
            The page you're looking for doesn't exist or has been moved. If it was a job, the vacancy may have been removed.
        </p>
        <div class="mt-6 flex flex-wrap justify-center gap-2">
            <a href="/jobs" class="inline-flex items-center justify-center gap-2 rounded-xl bg-lime px-5 py-2.5 text-sm font-bold text-lime-foreground transition-all hover:brightness-105">Browse latest jobs <x-icon name="arrow-right" /></a>
            <a href="/" class="inline-flex items-center justify-center rounded-xl border border-border bg-card px-5 py-2.5 text-sm font-semibold text-foreground transition-colors hover:border-brand hover:text-brand">Go home</a>
        </div>
    </div>
</div>
@endsection
