<?php

declare(strict_types=1);

namespace Patchlevel\EventSourcingPsalmPlugin\Tests\Valid\Command;

use Patchlevel\EventSourcing\Attribute\Id;

/** @api */
final class VerifyEmail
{
    public function __construct(
        #[Id]
        public readonly string $id,
    ) {
    }
}
