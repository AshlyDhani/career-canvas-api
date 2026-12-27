{{--
    One card of an email: a rounded block on the grey page, with a gap under it.
    The mails are a stack of these (see emails/layout.blade.php), so each one is
    a row of the layout's table.

    padding  the space inside the card
    bg       its background colour
    gap      the space under it, in pixels
    border   a colour for a thin outline, or nothing
--}}
@props(['padding' => '26px 28px', 'bg' => '#ffffff', 'gap' => 12, 'border' => null])
@php $font = \App\Domains\Shared\Support\EmailStyle::FONT; @endphp
<tr>
    <td style="padding:0 0 {{ (int) $gap }}px 0;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="{{ $bg }}" style="background-color:{{ $bg }}; border-radius:20px;{{ $border ? ' border:1px solid '.$border.';' : '' }}">
            <tr>
                <td class="card" style="padding:{{ $padding }}; font-family:{!! $font !!}; font-size:15px; line-height:24px; color:#1e293b;">
                    {{ $slot }}
                </td>
            </tr>
        </table>
    </td>
</tr>
