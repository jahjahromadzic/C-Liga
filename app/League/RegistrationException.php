<?php

namespace App\League;

use RuntimeException;

/** A team or a player cannot be added, changed or removed. */
final class RegistrationException extends RuntimeException
{
    use ShownToDelegate;
}
