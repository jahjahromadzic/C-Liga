<?php

namespace App\League;

use RuntimeException;

/** An award cannot be entered or the tournament cannot be submitted. */
final class SubmissionException extends RuntimeException
{
    use ShownToDelegate;
}
