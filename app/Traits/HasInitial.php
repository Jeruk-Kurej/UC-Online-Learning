<?php

namespace App\Traits;

use App\Support\Initials;

/**
 * First letter of the name, upper-cased, for avatar and logo placeholders.
 */
trait HasInitial
{
    public function getInitialAttribute(): string
    {
        return Initials::first($this->name);
    }
}
