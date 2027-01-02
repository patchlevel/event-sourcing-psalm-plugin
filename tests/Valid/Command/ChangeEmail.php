<?php

declare(strict_types=1);

namespace Patchlevel\EventSourcingPsalmPlugin\Tests\Valid\Command;

use Patchlevel\EventSourcing\Aggregate\Uuid;
use Patchlevel\EventSourcing\Attribute\Id;

/** @api */
final class ChangeEmail
{
    public function __construct(
        #[Id]
        public readonly Uuid $id,
        public readonly string $email,
    ) {
    }
}
