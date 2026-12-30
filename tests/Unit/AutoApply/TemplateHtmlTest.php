<?php

use App\Domains\AutoApply\Services\JobMatcher;
use App\Domains\AutoApply\Support\TemplateHtml;

/*
| A job seeker's CV arrives as an HTML file they made, and is opened by a
| browser on the server to print it. Nothing in it may run, load or reach out.
*/

it('takes out everything that could run or load, and keeps the words', function () {
    $clean = TemplateHtml::clean('<html><head><meta http-equiv="refresh" content="0;url=http://evil.test"><script>steal()</script>'
        .'<link rel="stylesheet" href="http://evil.test/a.css"><style>@import url(http://evil.test/b.css); .a{color:red}</style></head>'
        .'<body onload="go()"><iframe src="http://evil.test"></iframe><img src="file:///etc/passwd"><img src="http://evil.test/p.png">'
        .'<img src="photo.jpg"><a href="javascript:alert(1)">JavaScript: React</a><a href="mailto:me@example.com">mail</a>'
        .'<p>Skills: JavaScript: React</p></body></html>');

    expect($clean)
        ->not->toContain('<script')->not->toContain('steal()')
        ->not->toContain('<iframe')->not->toContain('<meta')->not->toContain('<link')
        ->not->toContain('onload')->not->toContain('@import')
        ->not->toContain('file:///')->not->toContain('evil.test')
        ->not->toContain('javascript:alert')
        ->toContain('src="photo.jpg"')
        ->toContain('mailto:me@example.com')
        ->toContain('Skills: JavaScript: React')
        ->toContain('.a{color:red}');
});

it('prints under a policy that lets nothing load, with the pictures carried inside', function () {
    $html = TemplateHtml::printable('<html><body><img src="photo.jpg"><div style="background:url(bg.png)"></div></body></html>', [
        'photo.jpg' => 'data:image/jpeg;base64,AAAA',
        'bg.png' => 'data:image/png;base64,BBBB',
    ], 'nonce123');

    expect($html)
        ->toStartWith('<!DOCTYPE html><meta charset="utf-8"><meta http-equiv="Content-Security-Policy"')
        ->toContain("default-src 'none'")
        ->toContain('src="data:image/jpeg;base64,AAAA"')
        ->toContain('url(data:image/png;base64,BBBB)')
        ->toContain('<script nonce="nonce123">');
});

it('lifts pictures carried inside a template out of it', function () {
    $data = 'data:image/png;base64,'.base64_encode(str_repeat('x', 300));
    $result = TemplateHtml::detach('<body><img src="'.$data.'"><img src="'.$data.'"><p>Hello</p></body>');

    expect($result['pictures'])->toHaveCount(1)
        ->and($result['html'])->not->toContain('base64')
        ->and($result['html'])->toContain('<img src="'.array_key_first($result['pictures']).'">')
        ->and(TemplateHtml::pictureNames($result['html']))->toBe([array_key_first($result['pictures'])]);
});

it('puts a new letter inside the template and leaves its design alone', function () {
    $template = '<html><head><style>.page{width:210mm}</style></head><body class="a4"><div class="page"><p>Dear Sir</p></div></body></html>';

    $letter = TemplateHtml::withBody($template, '<html><head><style>.page{width:1px}</style></head><body><div class="page"><p>Dear Ms Moyo</p><script>x()</script></div></body></html>');

    expect($letter)
        ->toContain('<style>.page{width:210mm}</style>')
        ->toContain('<body class="a4">')
        ->toContain('Dear Ms Moyo')
        ->not->toContain('Dear Sir')
        ->not->toContain('width:1px')
        ->not->toContain('<script');
});

it('changes a line of the CV only when it is found exactly once', function () {
    $cv = '<h1>IT Officer</h1><li>Ran the helpdesk</li><li>Ran the network</li><li>Ran</li>';

    $result = TemplateHtml::applyEdits($cv, [
        ['find' => '<h1>IT Officer</h1>', 'replace' => '<h1>Systems Administrator</h1>'],
        ['find' => 'Ran', 'replace' => 'Managed'],
        ['find' => 'Not in the CV', 'replace' => 'x'],
        ['find' => 'Ran the helpdesk', 'replace' => 'Ran the helpdesk<script>x()</script> for 200 users'],
    ]);

    expect($result['applied'])->toBe(2)
        ->and($result['missed'])->toBe(2)
        ->and($result['html'])->toBe('<h1>Systems Administrator</h1><li>Ran the helpdesk for 200 users</li><li>Ran the network</li><li>Ran</li>');
});

it('matches title words whole', function () {
    expect(JobMatcher::has('IT Officer', ['it']))->toBeTrue()
        ->and(JobMatcher::has('Credit Controller', ['IT']))->toBeFalse()
        ->and(JobMatcher::has('Graduate Trainee: Finance', ['graduate trainee']))->toBeTrue()
        ->and(JobMatcher::has('Accountant', []))->toBeFalse();
});
