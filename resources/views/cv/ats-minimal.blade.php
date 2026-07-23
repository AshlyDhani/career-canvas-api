<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $identity['name'] }} — CV</title>
    <style>
        /* ATS Minimal — compact, high density, one accent-free column. */
        * { box-sizing: border-box; }
        body { font-family: "DejaVu Sans", Arial, sans-serif; color: #111; font-size: 9.75pt; line-height: 1.35; margin: 0; }
        .cv-header { margin-bottom: 10px; }
        .cv-name { font-size: 16pt; font-weight: 700; margin: 0; }
        .cv-headline { font-size: 10pt; color: #333; }
        .cv-contact { font-size: 8.5pt; color: #555; margin-top: 2px; }
        .cv-section { margin-bottom: 9px; }
        .cv-section-title { font-size: 9.5pt; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; color: #000; margin: 0 0 4px; border-bottom: 0.75px solid #ccc; padding-bottom: 1px; }
        .cv-entry { margin-bottom: 6px; }
        .cv-entry-title { font-weight: 700; }
        .cv-entry-period { float: right; color: #666; font-size: 8.5pt; }
        .cv-entry-sub { color: #444; font-size: 8.75pt; }
        .cv-text { margin: 2px 0; }
        .cv-inline-list { margin: 1px 0; }
        .cv-bullets { margin: 2px 0 0; padding-left: 14px; }
        .cv-bullets li { margin-bottom: 1px; }
    </style>
</head>
<body>
    @include('cv.partials.body')
</body>
</html>
