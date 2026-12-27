{{-- The subscriber's alert in a small table: what, where, how often. --}}
@php
    $font = \App\Domains\Shared\Support\EmailStyle::FONT;
    $rows = ['Job types' => $summary['hubs'], 'Categories' => $summary['categories'], 'Cities' => $summary['locations'], 'How often' => $summary['frequency']];
@endphp
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#f5f7fa" style="background-color:#f5f7fa; border-radius:14px;">
    <tr>
        <td style="padding:6px 20px;">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                @foreach ($rows as $label => $value)
                    <tr>
                        <td width="104" valign="top" style="width:104px; padding:11px 0; border-top:{{ $loop->first ? '0' : '1px solid #e6eaf0' }}; font-family:{!! $font !!}; font-size:11px; line-height:20px; font-weight:700; letter-spacing:0.8px; text-transform:uppercase; color:#64748b;">{{ $label }}</td>
                        <td valign="top" style="padding:11px 0 11px 12px; border-top:{{ $loop->first ? '0' : '1px solid #e6eaf0' }}; font-family:{!! $font !!}; font-size:14px; line-height:20px; font-weight:600; color:#0a1930;">{{ $value }}</td>
                    </tr>
                @endforeach
            </table>
        </td>
    </tr>
</table>
