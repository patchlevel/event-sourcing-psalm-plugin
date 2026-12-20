<?php

declare(strict_types=1);

namespace Patchlevel\EventSourcingPsalmPlugin\Tests\Valid\Query;

/** @api */
final class GetEmail
{
    public function __construct(
        public readonly string $id,
    ) {
    }
}
