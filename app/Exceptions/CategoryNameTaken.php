<?php

namespace App\Exceptions;

/** The person already has a category with this name. A RuleViolation, so callers that do not care can show the message. */
class CategoryNameTaken extends RuleViolation
{
}
