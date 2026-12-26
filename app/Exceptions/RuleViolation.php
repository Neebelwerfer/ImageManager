<?php

namespace App\Exceptions;

use DomainException;

/**
 * A rule of the app was broken by what the person asked for (a name already taken, too deep, not allowed to give that role).
 * The message is written for the person and may be shown to them as it is. Anything else that goes wrong (a database error,
 * a full disk) is NOT a RuleViolation: it must reach Laravel's error handler and the log, never a form field.
 */
class RuleViolation extends DomainException
{
}
