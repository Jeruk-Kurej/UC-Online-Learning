<?php

namespace App\Policies\Concerns;

use Illuminate\Auth\Access\Response;

/**
 * A refusal carries the 403 text its page showed before the check moved into a policy. An empty text shows the plain
 * "Forbidden" page; a policy method that returns false would show "This action is unauthorized." instead.
 */
trait KeepsRefusalText
{
    protected function allowOnly(bool $allowed, string $text = ''): Response
    {
        return $allowed ? Response::allow() : Response::deny($text);
    }
}
