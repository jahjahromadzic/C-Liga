<?php

namespace App\League;

use RuntimeException;

/**
 * A draw cannot be made. The message is shown to the delegate (in Bosnian).
 */
final class DrawException extends RuntimeException {}
