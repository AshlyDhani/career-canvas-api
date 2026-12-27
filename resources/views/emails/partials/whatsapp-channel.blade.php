{{--
    The invitation to follow the WhatsApp Channel. Printed only when an admin
    has saved the channel's link (People, Newsletter).
--}}
@php $channelUrl = app(\App\Domains\Shared\Services\AlertSettings::class)->whatsappChannelUrl(); @endphp
@if ($channelUrl)
    <x-email.card bg="#e7f8ee" padding="22px 28px">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
            <tr>
                <td class="stack" valign="middle" style="font-family:{!! \App\Domains\Shared\Support\EmailStyle::FONT !!};">
                    <p style="margin:0; font-size:16px; line-height:22px; font-weight:700; color:#0a1930;">Jobs on WhatsApp too</p>
                    <p style="margin:4px 0 0 0; font-size:14px; line-height:21px; color:#3d5248;">Follow our channel and see new vacancies as they are posted. Your number stays private.</p>
                </td>
                <td class="stack stack-gap" valign="middle" align="right" style="padding-left:16px; white-space:nowrap;">
                    @include('emails.partials.button', ['url' => $channelUrl, 'label' => 'Follow the channel', 'style' => 'whatsapp', 'size' => 'small', 'align' => 'right', 'arrow' => false])
                </td>
            </tr>
        </table>
    </x-email.card>
@endif
