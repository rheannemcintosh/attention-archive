<?php

namespace App\Services\Tmdb;

use RuntimeException;

/**
 * TMDB could not be reached, refused the request or sent back something we
 * could not read.
 */
class TmdbUnavailableException extends RuntimeException {}
