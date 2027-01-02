<?php

declare(strict_types=1);

namespace Patchlevel\EventSourcingPsalmPlugin\Tests\Valid;

use Patchlevel\EventSourcing\Aggregate\BasicAggregateRoot;
use Patchlevel\EventSourcing\Aggregate\Uuid;
use Patchlevel\EventSourcing\Attribute\Apply;
use Patchlevel\EventSourcing\Attribute\Handle;
use Patchlevel\EventSourcing\Attribute\Id;
use Patchlevel\EventSourcing\Attribute\Inject;
use Patchlevel\EventSourcingPsalmPlugin\Tests\Valid\Command\ChangeEmail;
use Patchlevel\EventSourcingPsalmPlugin\Tests\Valid\Command\CreateInbox;
use Patchlevel\EventSourcingPsalmPlugin\Tests\Valid\Events\EmailChanged;

/** @api */
final class Inbox extends BasicAggregateRoot
{
    #[Id]
    private Uuid $id;
    private string $email = '';

    #[Handle]
    public static function create(CreateInbox $command, EventCollector $collector): self
    {
        $self = new self();
        $self->recordThat(new ProfileCreated($command->id, $command->email));
        $collector->recordThat($command);

        return $self;
    }

    #[Handle(ChangeEmail::class)]
    public function changeEmail(
        ChangeEmail $command,
        #[Inject('prefix')]
        string $prefix,
    ): void {
        if ($this->id->toString() === '' || $this->email === $command->email) {
            return;
        }

        $this->recordThat(new EmailChanged($prefix . $command->email));
    }

    #[Apply]
    protected function applyProfileCreated(ProfileCreated $event): void
    {
        $this->id = $event->id;
    }

    #[Apply]
    protected function applyEmailChanged(EmailChanged $event): void
    {
        $this->email = $event->email;
    }
}
