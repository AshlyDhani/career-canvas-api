{{--
    Two boxes under the jobs: the free CV builder and the paid CV writing
    service. An admin can switch them off (People, Newsletter).
--}}
@php
    use App\Domains\Seo\Support\SiteUrl;
    use App\Domains\Shared\Support\EmailStyle;

    $font = EmailStyle::FONT;
    $packages = array_filter((array) config('monetization.cv_packages'));
    $from = $packages !== [] ? '$'.rtrim(rtrim(number_format(min($packages) / 100, 2), '0'), '.') : null;
    $boxes = [
        [
            'label' => 'Free tool',
            'title' => 'Build your CV in minutes',
            'text' => 'Pick a template, fill in your details and download a clean, ATS-ready PDF.',
            'link' => 'Open the CV builder',
            'url' => SiteUrl::to('/cv/builder'),
        ],
        [
            'label' => 'CV writing',
            'title' => 'Have a professional write it',
            'text' => 'A CV written around the job you want, by a professional writer'.($from ? '. From '.$from.'.' : '.'),
            'link' => 'See the packages',
            'url' => SiteUrl::to('/cv'),
        ],
    ];
@endphp
@if (app(\App\Domains\Shared\Services\AlertSettings::class)->promoteCv())
    <tr>
        <td style="padding:0 0 12px 0;">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                <tr>
                    @foreach ($boxes as $box)
                        <td class="stack {{ $loop->first ? '' : 'stack-gap' }}" width="50%" valign="top" style="width:50%; padding:{{ $loop->first ? '0 6px 0 0' : '0 0 0 6px' }};">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#ffffff" style="background-color:#ffffff; border-radius:20px;">
                                <tr>
                                    <td style="padding:22px 22px 24px 22px; font-family:{!! $font !!};">
                                        @include('emails.partials.label', ['text' => $box['label'], 'gap' => 8, 'color' => '#0d7a6f'])
                                        <p style="margin:0; font-size:16px; line-height:22px; font-weight:700; color:#0a1930;">{{ $box['title'] }}</p>
                                        <p style="margin:6px 0 12px 0; font-size:14px; line-height:21px; color:#64748b;">{{ $box['text'] }}</p>
                                        <a href="{{ $box['url'] }}" style="font-size:14px; line-height:20px; font-weight:700; color:#0a1930; text-decoration:underline;">{{ $box['link'] }} &rarr;</a>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    @endforeach
                </tr>
            </table>
        </td>
    </tr>
@endif
