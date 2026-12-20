<?php

declare(strict_types=1);

namespace Patchlevel\EventSourcingPsalmPlugin\Tests\Invalid;

use Patchlevel\EventSourcing\Aggregate\BasicAggregateRoot;
use Patchlevel\EventSourcing\Aggregate\Uuid;
use Patchlevel\EventSourcing\Attribute\Apply;
use Patchlevel\EventSourcing\Attribute\Handle;
use Patchlevel\EventSourcing\Attribute\Id;
use Patchlevel\EventSourcingPsalmPlugin\Tests\Valid\Command\ChangeEmail;
use Patchlevel\EventSourcingPsalmPlugin\Tests\Valid\Command\RemoveEmail;
use Patchlevel\EventSourcingPsalmPlugin\Tests\Valid\Command\VerifyEmail;
use Patchlevel\EventSourcingPsalmPlugin\Tests\Valid\Events\EmailChanged;
use Patchlevel\EventSourcingPsalmPlugin\Tests\Valid\ProfileCreated;

/** @api */
final class Inbox extends BasicAggregateRoot
{
    #[Id]
    private Uuid $id;
    private string $email = '';

    #[Handle]
    public static function createWithoutReturn(ChangeEmail $command): void
    {
        $self = new self();
        $self->recordThat(new ProfileCreated($command->id, $command->email));
    }

    #[Handle]
    public function withoutId(RemoveEmail $command): void
    {
        if ($this->id->toString() !== $command->id) {
            return;
        }

        $this->recordThat(new EmailChanged(''));
    }

    #[Handle]
    public function withWrongId(VerifyEmail $command): void
    {
        $this->recordThat(new EmailChanged($this->email . $command->id));
    }

    #[Handle(ChangeEmail::class)]
    public function withScalarService(ChangeEmail $command, string $prefix): void
    {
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
