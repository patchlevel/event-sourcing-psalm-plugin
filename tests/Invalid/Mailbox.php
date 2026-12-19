<?php

declare(strict_types=1);

namespace Patchlevel\EventSourcingPsalmPlugin\Tests\Invalid;

use Patchlevel\EventSourcing\Aggregate\BasicAggregateRoot;
use Patchlevel\EventSourcing\Aggregate\Uuid;
use Patchlevel\EventSourcing\Attribute\Apply;
use Patchlevel\EventSourcing\Attribute\Id;
use Patchlevel\EventSourcing\Attribute\SuppressMissingApply;
use Patchlevel\EventSourcingPsalmPlugin\Tests\Valid\EmailEvent;
use Patchlevel\EventSourcingPsalmPlugin\Tests\Valid\Events\EmailBounced;
use Patchlevel\EventSourcingPsalmPlugin\Tests\Valid\Events\EmailChanged;
use Patchlevel\EventSourcingPsalmPlugin\Tests\Valid\Events\EmailRemoved;
use Patchlevel\EventSourcingPsalmPlugin\Tests\Valid\Events\EmailVerified;
use Patchlevel\EventSourcingPsalmPlugin\Tests\Valid\NameChanged;
use Patchlevel\EventSourcingPsalmPlugin\Tests\Valid\ProfileCreated;

/** @api */
#[SuppressMissingApply([EmailRemoved::class])]
final class Mailbox extends BasicAggregateRoot
{
    #[Id]
    private Uuid $id;
    private string $email = '';

    public static function create(Uuid $id, string $name): self
    {
        $self = new self();
        $self->recordThat(new ProfileCreated($id, $name));
        $self->recordThat(new NameChanged($name));

        return $self;
    }

    public function bounce(EmailBounced $event): void
    {
        $this->recordThat($event);
        $this->recordThat(new EmailRemoved());
    }

    public function email(): string
    {
        return $this->id->toString() . $this->email;
    }

    #[Apply]
    private function applyProfileCreated(ProfileCreated $event): void
    {
        $this->id = $event->id;
    }

    #[Apply]
    protected function applyEmailChanged(EmailChanged $event): void
    {
        $this->email = $event->email;
    }

    #[Apply(EmailChanged::class)]
    protected function applyEmailChangedAgain(EmailChanged $event): void
    {
        $this->email = $event->email;
    }

    #[Apply]
    protected function withoutParameter(): void
    {
        $this->email = '';
    }

    /** @param EmailChanged $event */
    #[Apply]
    protected function withoutType($event): void
    {
        $this->email = $event->email;
    }

    #[Apply]
    protected function withInterface(EmailEvent $event): void
    {
        $this->email = $event::class;
    }

    #[Apply]
    protected function withNullable(EmailRemoved|null $event): void
    {
        $this->email = $event === null ? '' : $event::class;
    }

    #[Apply]
    #[Apply]
    protected function twice(EmailRemoved $event): void
    {
        $this->email = $event::class;
    }

    #[Apply]
    #[Apply(EmailVerified::class)]
    protected function mixed(EmailVerified $event): void
    {
        $this->email = $event::class;
    }
}
