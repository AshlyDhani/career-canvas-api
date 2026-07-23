<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $identity['name'] }} — CV</title>
    <style>
        /* ATS Modern — single column, sans-serif, teal accent rule. */
        * { box-sizing: border-box; }
        body { font-family: "DejaVu Sans", Helvetica, Arial, sans-serif; color: #202124; font-size: 10.5pt; line-height: 1.5; margin: 0; }
        .cv-header { margin-bottom: 18px; }
        .cv-name { font-size: 21pt; font-weight: 700; margin: 0 0 2px; color: #0f766e; }
        .cv-headline { font-size: 11.5pt; color: #444; margin-bottom: 5px; }
        .cv-contact { font-size: 9pt; color: #555; }
        .cv-section { margin-bottom: 15px; }
        .cv-section-title { font-size: 11pt; font-weight: 700; text-transform: uppercase; letter-spacing: 1.5px; color: #0f766e; border-bottom: 2px solid #0f766e; padding-bottom: 3px; margin: 0 0 8px; }
        .cv-entry { margin-bottom: 10px; }
        .cv-entry-title { font-weight: 700; }
        .cv-entry-period { float: right; color: #666; font-size: 9pt; font-weight: 400; }
        .cv-entry-sub { color: #0f766e; font-size: 9.5pt; margin-bottom: 3px; }
        .cv-text { margin: 3px 0; }
        .cv-inline-list { margin: 2px 0; }
        .cv-bullets { margin: 4px 0 0; padding-left: 16px; }
        .cv-bullets li { margin-bottom: 3px; }
    </style>
</head>
<body>
    @include('cv.partials.body')
</body>
</html>
