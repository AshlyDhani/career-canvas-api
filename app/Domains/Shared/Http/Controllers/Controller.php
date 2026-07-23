<?php

namespace App\Domains\Shared\Http\Controllers;

/**
 * Base controller for every domain stream.
 *
 * Domain controllers (Jobs, Candidate, Employer, …) extend this so they share
 * one lineage without touching the framework's app/Http/Controllers/Controller.
 */
abstract class Controller
{
    //
}
