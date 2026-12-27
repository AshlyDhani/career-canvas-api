{{-- The small capital label that opens a card ("Your alert"). --}}
<p style="margin:0 0 {{ $gap ?? 12 }}px 0; font-family:{!! \App\Domains\Shared\Support\EmailStyle::FONT !!}; font-size:11px; line-height:16px; font-weight:700; letter-spacing:1.2px; text-transform:uppercase; color:{{ $color ?? '#64748b' }};">{{ $text }}</p>
