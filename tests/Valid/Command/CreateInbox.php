<?php

declare(strict_types=1);

namespace Patchlevel\EventSourcingPsalmPlugin\Tests\Valid\Command;

use Patchlevel\EventSourcing\Aggregate\Uuid;

/** @api */
final class CreateInbox
{
    public function __construct(
        public readonly Uuid $id,
        public readonly string $email,
    ) {
    }
}
