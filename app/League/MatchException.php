<?php

namespace App\League;

use RuntimeException;

/** A match cannot be started, finished, reopened or moved. */
final class MatchException extends RuntimeException
{
    use ShownToDelegate;
}
