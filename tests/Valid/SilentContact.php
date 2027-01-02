<?php

declare(strict_types=1);

namespace Patchlevel\EventSourcingPsalmPlugin\Tests\Valid;

use Patchlevel\EventSourcing\Attribute\SuppressMissingApply;
use Patchlevel\EventSourcingPsalmPlugin\Tests\Valid\Events\EmailRemoved;

/** @api */
#[SuppressMissingApply(SuppressMissingApply::ALL)]
final class SilentContact extends ContactBase
{
    public function removeEmail(): void
    {
        $this->recordThat(new EmailRemoved());
    }
}
