<?php

declare(strict_types=1);

namespace Patchlevel\EventSourcingPsalmPlugin\Tests\Valid\Command;

/** @api */
final class RemoveEmail
{
    public function __construct(
        public readonly string $id,
    ) {
    }
}
