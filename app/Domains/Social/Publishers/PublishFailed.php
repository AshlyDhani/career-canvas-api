<?php

namespace App\Domains\Social\Publishers;

use RuntimeException;

/** A platform refused a post or could not be reached. The message is safe to show an admin. */
class PublishFailed extends RuntimeException {}
