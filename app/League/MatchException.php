<?php

namespace App\League;

use RuntimeException;

/**
 * A match cannot be started, finished, reopened or moved. The message is shown to the delegate (in Bosnian).
 */
final class MatchException extends RuntimeException {}
