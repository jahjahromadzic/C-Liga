<?php

namespace App\League;

use RuntimeException;

/** A payment cannot be recorded or taken back. */
final class ChargeException extends RuntimeException
{
    use ShownToDelegate;
}
