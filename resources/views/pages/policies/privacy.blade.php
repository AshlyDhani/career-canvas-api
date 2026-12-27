@extends('layouts.app')

@php
    $email = config('site.contact_email');
    $analytics = config('site.ga.measurement_id') || config('site.gtm_id');
@endphp

@section('content')
<div class="bg-background">
  <section class="border-b border-border/60 bg-surface">
    <div class="mx-auto max-w-3xl px-6 py-12">
      <h1 class="font-display text-3xl font-semibold tracking-tight text-foreground md:text-4xl">Privacy Policy</h1>
      <p class="mt-3 text-lg leading-relaxed text-muted-foreground">This policy explains what we collect when you use Zimbabwe Jobs, why we collect it, and the control you have over it.</p>
      <p class="mt-4 text-sm text-muted-foreground">Last updated: <time datetime="2026-12-27">2026-12-27</time></p>
    </div>
  </section>

  <div class="mx-auto max-w-3xl px-6 py-12">
    <div class="prose-article">
      <h2>Who we are</h2>
    <p>
      Zimbabwe Jobs is a job listings platform covering vacancies in Zimbabwe, cruise-ship
      contracts and remote roles open to Zimbabweans. We are the data controller for the personal
      information described here.
    </p>

    <h2>What we collect</h2>
    <ul>
      <li>
        <strong>Account details</strong> - your name, email address and account type when you
        register.
      </li>
      <li>
        <strong>Candidate profile and CV data</strong> - the work history, education, skills and
        contact details you choose to add, plus any documents you upload.
      </li>
      <li>
        <strong>Activity</strong> - jobs you save, searches you run and applications you track, so
        the service works and we can improve it.
      </li>
      <li>
        <strong>Technical data</strong> - IP address, device and browser information, collected
        automatically to keep the service secure and reliable.
      </li>
    </ul>

    <h2>How we use it</h2>
    <ul>
      <li>To operate your account, CV builder and saved jobs.</li>
      <li>To show you relevant vacancies and, if you opt in, job alert emails.</li>
      <li>To let employers find candidates who have chosen to be discoverable.</li>
      <li>To detect fraudulent or scam listings and keep the platform safe.</li>
      <li>To fund the service through advertising.</li>
    </ul>

    <h2>Your CV and employer access</h2>
    <p>
      You control how visible your CV is: <strong>visible</strong>, <strong>anonymous</strong> or 
      <strong>hidden</strong>. Your contact details are stored separately from the rest of your
      profile and are <strong>never released to an employer automatically</strong>. An employer
      must request access, and you decide whether to accept or decline. If you decline, or ignore
      the request, they receive nothing.
    </p>

    <h2>Advertising and cookies</h2>
    <p>
      We show advertising to keep the site free to use. Some adverts are our own, or are placed
      by businesses that book space with us directly. For those we only count how many times an
      advert was shown and clicked, as totals and not per person. Other adverts are served by
      Google AdSense.
    </p>
    <p>
      Third party vendors, including Google, use cookies to serve ads based on your earlier
      visits to this site or to other websites. Google's use of advertising cookies lets it and
      its partners show you ads based on those visits. These cookies are set by Google, not by
      us, and we cannot read them.
    </p>
    <p>
      You can switch off personalised advertising in
      <a href="https://adssettings.google.com" target="_blank" rel="noopener">Google's Ads Settings</a>,
      and you can opt out of personalised ads from many other vendors at
      <a href="https://www.aboutads.info/choices" target="_blank" rel="noopener">aboutads.info</a>.
      You can also block or clear cookies in your browser. None of this limits the service: you
      can still browse and apply for every job. Google explains
      <a href="https://policies.google.com/technologies/partner-sites" target="_blank" rel="noopener">how it uses information from sites that use its services</a>,
      and our <a href="/cookies">Cookie Policy</a> lists what is stored in your browser.
    </p>
    @if ($analytics)
    <p>
      We use Google's measurement tools (Google Tag Manager and Google Analytics) to see how the
      site is used, for example which pages are read and roughly where visitors are. They can
      set their own cookies, and they report to us in totals, not by name.
    </p>
    @endif

    <h2>Sharing</h2>
    <p>
      We do not sell your personal information. We share it only with service providers who help
      us run the platform (hosting, email delivery, advertising), with employers where you have
      explicitly consented, and where we are legally required to.
    </p>

    <h2>Aggregated listings</h2>
    <p>
      Many vacancies on this site are collected from public sources and other job boards. Each
      listing shows its source and links back to it. If you are an employer or publisher and want
      a listing amended or removed, contact us and we will act on it.
    </p>

    <h2>Retention</h2>
    <p>
      We keep your account data for as long as your account is open. If you delete your account we
      remove your profile, CVs and uploaded documents. Some records are retained where the law
      requires it, for example for fraud prevention.
    </p>

    <h2>Your rights</h2>
    <p>
      You can access, correct, export or delete your data, withdraw consent, and object to
      processing. Account settings cover most of this directly; for anything else contact us and
      we will respond within a reasonable period.
    </p>

    <h2>Security</h2>
    <p>
      Uploaded documents are held on private storage and are not publicly addressable. Passwords
      are hashed. No system is perfectly secure, so please use a strong, unique password.
    </p>

    <h2>Contact</h2>
    <p>
      Send questions about this policy, or a request about your data,
      @if ($email) to <a href="mailto:{{ $email }}">{{ $email }}</a> or @endif
      through our <a href="/contact">Contact page</a>. Please include the email address on your
      account.
    </p>
    </div>
  </div>
</div>
@endsection
