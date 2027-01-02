<?php

declare(strict_types=1);

namespace Patchlevel\EventSourcingPsalmPlugin\Tests\Valid;

use Patchlevel\EventSourcing\Aggregate\Uuid;
use Patchlevel\EventSourcing\Attribute\Apply;
use Patchlevel\EventSourcing\Attribute\ChildAggregate;
use Patchlevel\EventSourcingPsalmPlugin\Tests\Valid\Events\EmailChanged;
use Patchlevel\EventSourcingPsalmPlugin\Tests\Valid\Events\EmailVerified;

/**
 * The apply methods of the parent class and of the child aggregate count as well.
 *
 * @api
 */
final class Contact extends ContactBase
{
    #[ChildAggregate]
    protected ContactDetails $details;

    public static function create(Uuid $id, string $name): self
    {
        $self = new self();
        $self->recordThat(new ProfileCreated($id, $name));
        $self->recordThat(new EmailVerified());

        return $self;
    }

    public function changeEmail(string $email): void
    {
        if ($this->details->email() === $email) {
            return;
        }

        $this->recordThat(new EmailChanged($email));
    }

    #[Apply]
    protected function applyEmailVerified(EmailVerified|null $event): void
    {
        if ($event === null || !$event->verified) {
            return;
        }

        $this->details = new ContactDetails();
    }
}
