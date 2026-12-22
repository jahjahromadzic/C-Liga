<?php

namespace App\League;

use RuntimeException;

/** A draw cannot be made. */
final class DrawException extends RuntimeException
{
    use ShownToDelegate;
}
