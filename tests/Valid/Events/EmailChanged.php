<?php

declare(strict_types=1);

namespace Patchlevel\EventSourcingPsalmPlugin\Tests\Valid\Events;

/** @api */
final class EmailChanged
{
    public function __construct(
        public readonly string $email,
    ) {
    }
}
