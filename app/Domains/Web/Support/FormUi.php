<?php

namespace App\Domains\Web\Support;

/**
 * Class strings shared by the employer forms (the page and its Blade
 * components), so a field looks the same wherever it is rendered.
 */
final class FormUi
{
    public const INPUT = 'w-full rounded-xl border border-border bg-background px-3.5 py-2.5 text-sm text-foreground shadow-sm outline-none transition placeholder:text-muted-foreground/60 hover:border-foreground/25 focus:border-brand focus:ring-4 focus:ring-brand/10 disabled:cursor-not-allowed disabled:opacity-60 aria-[invalid=true]:border-destructive aria-[invalid=true]:ring-destructive/10';

    public const PRIMARY = 'inline-flex items-center justify-center gap-2 rounded-xl bg-lime px-5 py-2.5 text-sm font-semibold text-lime-foreground shadow-sm transition hover:brightness-105 active:scale-[0.98] disabled:cursor-not-allowed disabled:opacity-60';

    public const SECONDARY = 'inline-flex items-center justify-center gap-2 rounded-xl border border-border bg-card px-4 py-2.5 text-sm font-semibold text-foreground shadow-sm transition hover:border-brand/40 hover:text-brand active:scale-[0.98] disabled:cursor-not-allowed disabled:opacity-60';

    public const SMALL = 'inline-flex items-center justify-center gap-1.5 rounded-lg border border-border bg-card px-3 py-1.5 text-xs font-semibold text-foreground transition hover:border-brand/40 hover:text-brand disabled:cursor-not-allowed disabled:opacity-60';
}
