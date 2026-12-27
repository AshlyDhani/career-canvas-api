@extends('layouts.app')

@php
    $analytics = config('site.ga.measurement_id') || config('site.gtm_id');
@endphp

@section('content')
<div class="bg-background">
  <section class="border-b border-border/60 bg-surface">
    <div class="mx-auto max-w-3xl px-6 py-12">
      <h1 class="font-display text-3xl font-semibold tracking-tight text-foreground md:text-4xl">Cookie Policy</h1>
      <p class="mt-3 text-lg leading-relaxed text-muted-foreground">Cookies are small files stored by your browser. Here is what this site keeps in your browser, what our advertising partner keeps there, and how you control it.</p>
      <p class="mt-4 text-sm text-muted-foreground">Last updated: <time datetime="2026-12-27">2026-12-27</time></p>
    </div>
  </section>

  <div class="mx-auto max-w-3xl px-6 py-12">
    <div class="prose-article">
      <h2>What this site stores</h2>
    <p>
      Reading jobs, guides and company pages sets one cookie of our own at most. It is named
      <code>jz_alert_prompt</code> and is set when the box inviting you to job alerts is shown,
      so that the box does not come back on every page. It holds a single word, nothing about
      you, and it expires by itself: after about a month, or after a year once you have
      subscribed. When you sign in, your
      browser keeps a sign-in token in its own storage so that you stay signed in, and the CV
      builder keeps your draft there so you do not lose your work. The account, employer and
      advertiser dashboards use a session cookie while you are signed in. None of these is used
      to follow you across other sites, and signing out removes the sign-in token.
    </p>

    <h2>Advertising</h2>
    <p>
      We show ads to keep Zimbabwe Jobs free for job seekers. Some are served by our advertising
      partner, Google. Third party vendors, including Google, use cookies to serve ads based on
      your earlier visits to this site or to other websites, to measure whether an ad was seen,
      and to limit how often the same ad is repeated. These cookies are set by Google, not by
      us.
    </p>
    @if ($analytics)

    <h2>Measuring visits</h2>
    <p>
      We use Google's measurement tools (Google Tag Manager and Google Analytics) to see which
      pages are read and how visitors find the site. They can set their own cookies, and they
      report to us in totals, not by name.
    </p>
    @endif

    <h2>Your choices</h2>
    <p>
      You can switch off personalised advertising in
      <a href="https://adssettings.google.com" target="_blank" rel="noopener">Google's Ads Settings</a>,
      or opt out of personalised ads from many vendors at
      <a href="https://www.aboutads.info/choices" target="_blank" rel="noopener">aboutads.info</a>.
      You can also block or clear cookies at any time in your browser settings. Whatever you
      choose, every listing stays browsable and you can still apply. See our
      <a href="/privacy">Privacy Policy</a> for how we handle personal information more broadly.
    </p>
    </div>
  </div>
</div>
@endsection
