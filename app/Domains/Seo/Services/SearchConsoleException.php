<?php

namespace App\Domains\Seo\Services;

use RuntimeException;

/** Search Console could not be read. The message says what to do about it, in the admin's words. */
class SearchConsoleException extends RuntimeException {}
