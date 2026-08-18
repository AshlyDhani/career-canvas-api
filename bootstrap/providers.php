<?php

use App\Domains\Aggregation\Providers\AggregationServiceProvider;
use App\Domains\Employer\Providers\ApplyRoutingServiceProvider;
use App\Providers\AppServiceProvider;
use App\Providers\RouteServiceProvider;

return [
    AppServiceProvider::class,
    RouteServiceProvider::class,
    // Stream A2 — Aggregation (self-contained: registers its commands + scheduler).
    AggregationServiceProvider::class,
    // Apply routing — syndication commands + the lapsed-listing sweep.
    ApplyRoutingServiceProvider::class,
];
