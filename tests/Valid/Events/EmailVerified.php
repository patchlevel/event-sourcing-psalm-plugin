<?php

declare(strict_types=1);

namespace Patchlevel\EventSourcingPsalmPlugin\Tests\Valid\Events;

/** @api */
final class EmailVerified
{
    public function __construct(
        public readonly bool $verified = true,
    ) {
    }
}
