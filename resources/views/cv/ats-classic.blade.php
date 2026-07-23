<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $identity['name'] }} — CV</title>
    <style>
        /* ATS Classic — single column, serif, generous headings. */
        * { box-sizing: border-box; }
        body { font-family: "DejaVu Serif", Georgia, "Times New Roman", serif; color: #1a1a1a; font-size: 11pt; line-height: 1.45; margin: 0; }
        .cv-header { border-bottom: 2px solid #1a1a1a; padding-bottom: 10px; margin-bottom: 16px; }
        .cv-name { font-size: 22pt; margin: 0 0 2px; letter-spacing: 0.5px; }
        .cv-headline { font-size: 12pt; font-style: italic; color: #333; margin-bottom: 4px; }
        .cv-contact { font-size: 9.5pt; color: #444; }
        .cv-section { margin-bottom: 14px; }
        .cv-section-title { font-size: 12.5pt; text-transform: uppercase; letter-spacing: 1px; border-bottom: 1px solid #999; padding-bottom: 2px; margin: 0 0 8px; }
        .cv-entry { margin-bottom: 9px; }
        .cv-entry-head { }
        .cv-entry-title { font-weight: bold; }
        .cv-entry-period { float: right; color: #555; font-size: 9.5pt; }
        .cv-entry-sub { font-style: italic; color: #444; font-size: 10pt; margin-bottom: 3px; }
        .cv-text { margin: 3px 0; }
        .cv-inline-list { margin: 2px 0; }
        .cv-bullets { margin: 4px 0 0; padding-left: 18px; }
        .cv-bullets li { margin-bottom: 2px; }
    </style>
</head>
<body>
    @include('cv.partials.body')
</body>
</html>
