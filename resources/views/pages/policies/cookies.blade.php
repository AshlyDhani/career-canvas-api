@extends('layouts.app')

@section('content')
<div class="bg-background">
  <section class="border-b border-border/60 bg-surface">
    <div class="mx-auto max-w-3xl px-6 py-12">
      <h1 class="font-display text-3xl font-semibold tracking-tight text-foreground md:text-4xl">Cookie Policy</h1>
      <p class="mt-3 text-lg leading-relaxed text-muted-foreground">Cookies are small files stored by your browser. Here is exactly what we use them for, and how to change your mind.</p>
      <p class="mt-4 text-sm text-muted-foreground">Last updated: <time datetime="2026-08-13">2026-08-13</time></p>
    </div>
  </section>

  <div class="mx-auto max-w-3xl px-6 py-12">
    <div class="prose-article">
      <h2>Strictly necessary</h2>
    <p>
      These keep the site working - remembering that you are signed in, and holding your cookie
      choice so we stop asking. They cannot be switched off, and they are not used to track you
      across other sites.
    </p>

    <h2>Advertising</h2>
    <p>
      We show ads to keep Zimbabwe Jobs free for job seekers. Advertising cookies help measure
      whether an ad was seen and limit how often the same ad is repeated. These are set by our
      advertising partner, Google. You can limit ad personalisation in your Google ad settings or
      in your browser settings.
    </p>

    <h2>Your choices</h2>
    <p>
      You can block or clear cookies at any time in your browser settings. Every listing stays
      browsable and every application stays open either way. See our 
      <a href="/privacy">Privacy Policy</a> for how we handle personal information more
      broadly.
    </p>
    </div>
  </div>
</div>
@endsection
