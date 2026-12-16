<?php

declare(strict_types=1);

namespace Patchlevel\EventSourcingPsalmPlugin\Tests\Invalid;

use Patchlevel\EventSourcing\Aggregate\BasicChildAggregate;
use Patchlevel\EventSourcing\Attribute\Apply;
use Patchlevel\EventSourcingPsalmPlugin\Tests\Valid\NameChanged;

/** @api */
final class PersonalInformation extends BasicChildAggregate
{
    private string $name;

    #[Apply]
    protected function applyNameChanged(NameChanged $event): void
    {
        $this->name = $event->name;
        $this->recordThat(new NameChanged($event->name));
    }

    public function name(): string
    {
        return $this->name;
    }
}
