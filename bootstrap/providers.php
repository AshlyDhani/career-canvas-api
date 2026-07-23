<?php

return [
    App\Providers\AppServiceProvider::class,
    App\Providers\RouteServiceProvider::class,
    // Stream A2 — Aggregation (self-contained: registers its commands + scheduler).
    App\Domains\Aggregation\Providers\AggregationServiceProvider::class,
];
