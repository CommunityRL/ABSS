<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A request broke a business rule (BR-xx). The message is safe to show to the user (FR-25).
 * Thrown inside transactions, so nothing from the failed operation is committed.
 */
class BusinessRuleException extends RuntimeException {}
