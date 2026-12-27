{{--
    The embed widget as a standalone page, for an <iframe> on an employer's own
    website. Self-contained: its styles are inline and it loads no scripts.
--}}
@extends('layouts.bare')

@section('title', $company ? 'Jobs at '.$company['name'] : 'Jobs')
@section('html-attributes') data-theme="{{ $theme }}" @endsection

@push('head')
    <base target="_blank">
    <style>
        :root { --bg: #ffffff; --fg: #0a1930; --muted: #5a6b85; --border: #e6e8ee; --chip: #eef1f5; --accent: #0d7a6f; --link: #0d7a6f; --salary: #3f7d19; color-scheme: light; }
        html[data-theme="dark"] { --bg: #0f1729; --fg: #e6edf7; --muted: #8ba0bd; --border: rgba(255, 255, 255, .1); --chip: rgba(255, 255, 255, .1); --link: #5fd4c4; --salary: #8fd14f; color-scheme: dark; }
        @media (prefers-color-scheme: dark) {
            html[data-theme="auto"] { --bg: #0f1729; --fg: #e6edf7; --muted: #8ba0bd; --border: rgba(255, 255, 255, .1); --chip: rgba(255, 255, 255, .1); --link: #5fd4c4; --salary: #8fd14f; color-scheme: dark; }
        }
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; padding: 16px; background: var(--bg); color: var(--fg); font-family: ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; -webkit-font-smoothing: antialiased; }
        .head { display: flex; align-items: center; gap: 8px; margin: 0 0 16px; }
        .head h1 { margin: 0; font-size: 16px; font-weight: 600; }
        .pill { display: inline-block; border-radius: 999px; padding: 2px 8px; font-size: 11px; font-weight: 600; background: var(--chip); color: var(--muted); }
        .pill.solid { background: var(--accent); color: #fff; }
        .grid { display: grid; gap: 12px; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); }
        .card { display: flex; flex-direction: column; border: 1px solid var(--border); border-radius: 16px; padding: 16px; background: var(--bg); color: inherit; text-decoration: none; transition: border-color .2s, transform .2s; }
        .card:hover, .card:focus-visible { border-color: var(--accent); transform: translateY(-2px); outline: none; }
        .title, .meta, .salary { display: block; }
        .title { font-size: 15px; font-weight: 600; line-height: 1.35; }
        .meta { margin-top: 4px; font-size: 12px; color: var(--muted); }
        .salary { margin-top: 8px; font-size: 13px; font-weight: 600; color: var(--salary); }
        .badges { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 10px; }
        .empty { border: 1px dashed var(--border); border-radius: 12px; padding: 24px; text-align: center; font-size: 14px; color: var(--muted); }
        .foot { margin-top: 16px; text-align: right; font-size: 12px; }
        .foot a { color: var(--link); font-weight: 600; text-decoration: none; }
    </style>
@endpush

@section('content')
    @if ($company)
        <div class="head">
            <h1>{{ $company['name'] }}</h1>
            @if ($company['is_verified'] ?? false)
                <span class="pill solid">Verified</span>
            @endif
        </div>
    @endif

    @if (! $found)
        <div class="empty">These job listings are not available.</div>
    @elseif ($jobs === [])
        <div class="empty">No open positions right now. Check back soon.</div>
    @else
        <div class="grid">
            @foreach ($jobs as $job)
                <a class="card" href="{{ $job['url'] }}" target="_blank" rel="noopener">
                    <span class="title">{{ $job['title'] }}</span>
                    @if ($job['location'])
                        <span class="meta">{{ $job['location'] }}</span>
                    @endif
                    @if ($job['salary'] !== '')
                        <span class="salary">{{ $job['salary'] }}</span>
                    @endif
                    @if ($job['featured'] || $job['badges'] !== [])
                        <span class="badges">
                            @if ($job['featured'])
                                <span class="pill solid">Featured</span>
                            @endif
                            @foreach ($job['badges'] as $badge)
                                <span class="pill">{{ $badge }}</span>
                            @endforeach
                        </span>
                    @endif
                </a>
            @endforeach
        </div>
    @endif

    @if ($poweredBy)
        <div class="foot"><a href="{{ $poweredBy['url'] }}" target="_blank" rel="noopener">{{ $poweredBy['label'] }}</a></div>
    @endif
@endsection
