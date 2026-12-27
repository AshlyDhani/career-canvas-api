{{--
    A button that survives Outlook: the colour sits on the table cell, the link fills it.

    $style  primary (lime, the one main action of a mail), dark (navy),
            whatsapp (green) or quiet (outlined)
    $size   regular or small
    $wide   true: full width on a phone
--}}
@php
    $font = \App\Domains\Shared\Support\EmailStyle::FONT;
    [$bg, $fg, $line] = match ($style ?? 'primary') {
        'dark' => ['#0a1930', '#ffffff', '#0a1930'],
        'whatsapp' => ['#1faa53', '#ffffff', '#1faa53'],
        'quiet' => ['#ffffff', '#0a1930', '#d5dce6'],
        default => ['#c6f24e', '#0a1930', '#c6f24e'],
    };
    $small = ($size ?? 'regular') === 'small';
@endphp
<table role="presentation" class="{{ ($wide ?? true) && ! $small ? 'wide' : '' }}" cellpadding="0" cellspacing="0" border="0" align="{{ $align ?? 'left' }}" style="margin:0;">
    <tr>
        <td align="center" bgcolor="{{ $bg }}" style="background-color:{{ $bg }}; border:1px solid {{ $line }}; border-radius:{{ $small ? '10px' : '12px' }};">
            <a href="{{ $url }}" style="display:inline-block; padding:{{ $small ? '8px 16px' : '13px 26px' }}; font-family:{!! $font !!}; font-size:{{ $small ? '13px' : '15px' }}; line-height:20px; font-weight:700; color:{{ $fg }}; text-decoration:none; border-radius:{{ $small ? '10px' : '12px' }}; white-space:nowrap;">{{ $label }}{!! ($arrow ?? true) ? ' &rarr;' : '' !!}</a>
        </td>
    </tr>
</table>
