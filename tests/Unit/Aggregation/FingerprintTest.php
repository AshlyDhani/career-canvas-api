<?php

use App\Domains\Aggregation\Support\Fingerprint;

it('is stable across trivial formatting differences', function () {
    $a = Fingerprint::make('Senior Software Engineer', 'DPO Group', 'Harare');
    $b = Fingerprint::make('  senior   software  engineer ', 'dpo group!', 'HARARE');

    expect($a)->toBe($b);
});

it('differs when the location differs', function () {
    $harare = Fingerprint::make('Accountant', 'Delta', 'Harare');
    $bulawayo = Fingerprint::make('Accountant', 'Delta', 'Bulawayo');

    expect($harare)->not->toBe($bulawayo);
});

it('differs when the company differs', function () {
    $a = Fingerprint::make('Accountant', 'Delta', 'Harare');
    $b = Fingerprint::make('Accountant', 'Econet', 'Harare');

    expect($a)->not->toBe($b);
});

it('handles null components without error', function () {
    expect(Fingerprint::make('Accountant', null, null))
        ->toBe(Fingerprint::make('accountant', '', ''));
});
