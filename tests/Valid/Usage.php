<?php

namespace Patchlevel\EventSourcingPsalmPlugin\Tests\Valid;

use Patchlevel\EventSourcing\Aggregate\Uuid;

/** @api */
final class Usage
{
    public function do(): string
    {
        $profile = Profile::create(Uuid::generate(), 'peter');
        $profile->rename('paul');

        return $profile->id()->toString();
    }
}
