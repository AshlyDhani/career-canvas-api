{{--
    The one layout every branded email uses.

    A mail is a stack of rounded cards on a soft grey page: the logo, a navy
    card with the headline, then whatever cards the mail adds, then the small
    print. Email clients ignore most modern CSS, so underneath it is
    deliberately old-fashioned: nested tables, every style inline, and a single
    600px column that shrinks to the screen. The only image is the logo, and
    its alt text is styled to read as the wordmark when images are blocked.

    Sections a mail can fill:
      eyebrow   small label at the top right, beside the logo ("Job alert")
      pill      the tag above the headline ("Weekly job alert")
      heading   the headline, on the navy card
      intro     one or two lines under the headline
      content   the cards: a run of <x-email.card> (each one is a table row)
      footer    why the reader got this mail, with their manage/unsubscribe links

    $preheader (optional): the preview line an inbox shows next to the subject.
--}}
@php
    use App\Domains\Seo\Support\SiteUrl;
    use App\Domains\Shared\Support\EmailStyle;

    $siteName = config('seo.site.name', config('app.name'));
    $siteUrl = SiteUrl::home();
    $font = EmailStyle::FONT;
    $socials = array_filter((array) config('site.socials'));
    $socialNames = ['facebook' => 'Facebook', 'twitter' => 'X', 'linkedin' => 'LinkedIn', 'instagram' => 'Instagram'];
@endphp
<!DOCTYPE html>
<html lang="en" xmlns="http://www.w3.org/1999/xhtml">
<head>
    <meta charset="utf-8">
    <meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="x-apple-disable-message-reformatting">
    <meta name="format-detection" content="telephone=no, date=no, address=no, email=no">
    <meta name="color-scheme" content="light">
    <meta name="supported-color-schemes" content="light">
    <title>{{ $title ?? $siteName }}</title>
    <style>
        body { margin: 0; padding: 0; width: 100% !important; -webkit-text-size-adjust: 100%; -ms-text-size-adjust: 100%; }
        table { border-collapse: separate; mso-table-lspace: 0; mso-table-rspace: 0; }
        img { border: 0; line-height: 100%; outline: none; text-decoration: none; }
        a { text-decoration: none; }
        @media only screen and (max-width: 620px) {
            .container { width: 100% !important; }
            .outer { padding: 20px 12px 8px 12px !important; }
            .hero { padding: 28px 22px 30px 22px !important; }
            .card { padding-left: 20px !important; padding-right: 20px !important; }
            .heading { font-size: 25px !important; line-height: 31px !important; }
            .eyebrow { font-size: 10px !important; letter-spacing: 1px !important; }
            .stack { display: block !important; width: 100% !important; box-sizing: border-box; padding-left: 0 !important; padding-right: 0 !important; text-align: left !important; }
            .stack table { float: none !important; }
            .stack-gap { padding: 12px 0 0 0 !important; }
            .wide a { display: block !important; }
            .wide, .wide td { width: 100% !important; }
            .small-print { padding-left: 16px !important; padding-right: 16px !important; }
        }
    </style>
</head>
<body style="margin:0; padding:0; background-color:{{ EmailStyle::CANVAS }};">
    @isset($preheader)
        {{-- Inbox preview text. Hidden in the opened mail; the trail of blanks keeps the body out of the preview. --}}
        <div style="display:none; max-height:0; overflow:hidden; opacity:0; color:{{ EmailStyle::CANVAS }}; font-size:1px; line-height:1px;">{{ $preheader }}{!! str_repeat('&nbsp;&zwnj;', 40) !!}</div>
    @endisset

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="{{ EmailStyle::CANVAS }}" style="background-color:{{ EmailStyle::CANVAS }};">
        <tr>
            <td align="center" class="outer" style="padding:32px 16px 12px 16px;">
                <table role="presentation" class="container" width="600" cellpadding="0" cellspacing="0" border="0" style="width:600px; max-width:600px;">

                    {{-- Logo and label --}}
                    <tr>
                        <td style="padding:0 6px 20px 6px;">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                                <tr>
                                    <td align="left" valign="middle">
                                        <a href="{{ $siteUrl }}" style="text-decoration:none;">
                                            <img src="{{ EmailStyle::logoUrl() }}" width="176" height="31" alt="ZimbabweJobs"
                                                 style="display:block; width:176px; height:auto; border:0; font-family:{!! $font !!}; font-size:21px; line-height:31px; font-weight:800; letter-spacing:-0.3px; color:{{ EmailStyle::NAVY }};">
                                        </a>
                                    </td>
                                    <td align="right" valign="middle" class="eyebrow" style="font-family:{!! $font !!}; font-size:11px; line-height:16px; font-weight:700; letter-spacing:1.4px; text-transform:uppercase; color:{{ EmailStyle::MUTED }};">
                                        @yield('eyebrow')
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    {{-- Headline card --}}
                    <tr>
                        <td style="padding:0 0 12px 0;">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="{{ EmailStyle::NAVY }}" style="background-color:{{ EmailStyle::NAVY }}; border-radius:20px;">
                                <tr>
                                    <td class="hero" style="padding:36px 36px 38px 36px;">
                                        @hasSection('pill')
                                            <table role="presentation" cellpadding="0" cellspacing="0" border="0">
                                                <tr>
                                                    <td bgcolor="#17294a" style="background-color:#17294a; border-radius:999px; padding:5px 12px; font-family:{!! $font !!}; font-size:11px; line-height:16px; font-weight:700; letter-spacing:1.2px; text-transform:uppercase; color:{{ EmailStyle::LIME }};">
                                                        @yield('pill')
                                                    </td>
                                                </tr>
                                            </table>
                                        @endif
                                        <h1 class="heading" style="margin:{{ View::hasSection('pill') ? '16px' : '0' }} 0 0 0; font-family:{!! $font !!}; font-size:30px; line-height:37px; font-weight:800; letter-spacing:-0.6px; color:#ffffff;">@yield('heading')</h1>
                                        @hasSection('intro')
                                            <p style="margin:12px 0 0 0; font-family:{!! $font !!}; font-size:15px; line-height:24px; color:#b9c5d8;">@yield('intro')</p>
                                        @endif
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    @yield('content')

                    {{-- Small print --}}
                    <tr>
                        <td class="small-print" align="center" style="padding:16px 28px 24px 28px; font-family:{!! $font !!}; font-size:12px; line-height:19px; color:#6b7a90;">
                            @yield('footer')
                            <p style="margin:16px 0 0 0;">
                                <a href="{{ SiteUrl::jobs() }}" style="color:#475569; font-weight:600; text-decoration:none;">Browse jobs</a>
                                <span style="color:#c3cbd6;">&nbsp;&nbsp;|&nbsp;&nbsp;</span>
                                <a href="{{ SiteUrl::to('/cv/builder') }}" style="color:#475569; font-weight:600; text-decoration:none;">Free CV builder</a>
                                <span style="color:#c3cbd6;">&nbsp;&nbsp;|&nbsp;&nbsp;</span>
                                <a href="{{ SiteUrl::blog() }}" style="color:#475569; font-weight:600; text-decoration:none;">Career advice</a>
                                @if (config('site.contact_email'))
                                    <span style="color:#c3cbd6;">&nbsp;&nbsp;|&nbsp;&nbsp;</span>
                                    <a href="mailto:{{ config('site.contact_email') }}" style="color:#475569; font-weight:600; text-decoration:none;">Contact us</a>
                                @endif
                            </p>
                            @if ($socials !== [])
                                <p style="margin:6px 0 0 0;">
                                    @foreach ($socials as $network => $href)
                                        <a href="{{ $href }}" style="color:#6b7a90; text-decoration:underline;">{{ $socialNames[$network] ?? ucfirst($network) }}</a>@if (! $loop->last)<span style="color:#c3cbd6;">&nbsp;&nbsp;&middot;&nbsp;&nbsp;</span>@endif
                                    @endforeach
                                </p>
                            @endif
                            <p style="margin:16px 0 0 0; color:#94a1b3;">
                                &copy; {{ date('Y') }} <a href="{{ $siteUrl }}" style="color:#94a1b3; text-decoration:none;">{{ $siteName }}</a>@if (config('site.contact_location')), {{ config('site.contact_location') }}@endif.
                                We never charge job seekers a fee to apply.
                            </p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
