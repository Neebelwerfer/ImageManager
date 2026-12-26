<?php

namespace Tests\Support;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Refusals are checked precisely: a different exception (a database error, a typo, a broken rule) must fail the test,
 * never count as "refused".
 */
trait AssertsRefusals
{
    /** Refused with exactly this exception class. */
    private function assertRefused(string $class, callable $action, string $why = ''): void
    {
        try {
            $action();
        } catch (\Throwable $e) {
            $this->assertInstanceOf($class, $e, $why . ' (got ' . $e::class . ': ' . $e->getMessage() . ')');

            return;
        }
        $this->fail('Expected ' . $class . '. ' . $why);
    }

    /** Refused by exactly this rule: a refusal for another reason fails the test. */
    private function assertRefusedWith(string $message, callable $action, string $why = ''): void
    {
        try {
            $action();
        } catch (\Throwable $e) {
            $this->assertSame($message, $e->getMessage(), $why . ' (got ' . $e::class . ')');

            return;
        }
        $this->fail('Expected the refusal "' . $message . '". ' . $why);
    }

    /** Refused for rights: no right = AuthorizationException, no access at all = ModelNotFoundException (404). */
    private function assertRefusedForRights(callable $action, string $why = ''): void
    {
        try {
            $action();
        } catch (\Throwable $e) {
            $this->assertTrue(
                $e instanceof AuthorizationException || $e instanceof ModelNotFoundException,
                $why . ' (got ' . $e::class . ': ' . $e->getMessage() . ')',
            );

            return;
        }
        $this->fail('Expected the action to be refused. ' . $why);
    }
}
