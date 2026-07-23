<?php

use Illuminate\Foundation\Testing\RefreshDatabase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
| Feature tests get the full application bootstrap and a fresh migrated
| database per test (RefreshDatabase). Unit tests stay lightweight.
*/

pest()->extend(Tests\TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations & Helpers
|--------------------------------------------------------------------------
*/

/**
 * Assert a response body matches the shared success envelope (docs/API.md).
 */
expect()->extend('toBeSuccessEnvelope', function () {
    expect($this->value)->toHaveKey('success')
        ->and($this->value['success'])->toBeTrue()
        ->and($this->value)->toHaveKey('data');

    return $this;
});
