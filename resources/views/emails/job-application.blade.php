{{-- An application as the employer reads it: the person's own words, no site design. --}}
<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8"></head>
<body style="margin:0; padding:0;">
<div style="font-family:Arial, Helvetica, sans-serif; font-size:14px; line-height:1.6; color:#111111;">
@foreach (preg_split('/\R{2,}/', trim($body)) as $paragraph)
<p style="margin:0 0 14px 0;">{!! nl2br(e(trim($paragraph))) !!}</p>
@endforeach
</div>
</body>
</html>
