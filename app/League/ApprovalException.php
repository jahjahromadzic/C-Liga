<?php

namespace App\League;

use RuntimeException;

/**
 * A tournament cannot be approved or reopened. The message is shown to the admin (in Bosnian).
 */
final class ApprovalException extends RuntimeException {}
