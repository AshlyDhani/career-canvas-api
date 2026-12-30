<?php

namespace App\Domains\AutoApply\Exceptions;

use RuntimeException;

/**
 * The writer cannot be used just now (no key, a refused key, a rate limit, no
 * connection). Nothing is wrong with the advert: stop the run and try the same
 * adverts again later.
 */
class WriterUnavailable extends RuntimeException {}
