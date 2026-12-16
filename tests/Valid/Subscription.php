<?php

namespace Patchlevel\EventSourcingPsalmPlugin\Tests\Valid;

use Patchlevel\EventSourcing\Aggregate\BasicAggregateRoot;
use Patchlevel\EventSourcing\Aggregate\Uuid;
use Patchlevel\EventSourcing\Attribute\Apply;
use Patchlevel\EventSourcing\Attribute\Id;

/** @api */
final class Subscription extends BasicAggregateRoot
{
    #[Id]
    private Uuid $id;

    public static function create(Uuid $id): self
    {
        $self = new self();
        $self->recordThat(new ProfileCreated($id, 'subscription'));

        return $self;
    }

    #[Apply]
    protected function applyProfileCreated(ProfileCreated $event): void
    {
        $this->id = $event->id;
    }
}
