<?php

declare(strict_types=1);

namespace Patchlevel\EventSourcingPsalmPlugin\Tests\Valid;

use Patchlevel\EventSourcing\Aggregate\AggregateRoot;
use Patchlevel\EventSourcing\Aggregate\AggregateRootAttributeBehaviour;
use Patchlevel\EventSourcing\Aggregate\Uuid;
use Patchlevel\EventSourcing\Attribute\Apply;
use Patchlevel\EventSourcing\Attribute\Id;
use Patchlevel\EventSourcing\Attribute\SuppressMissingApply;
use Patchlevel\EventSourcingPsalmPlugin\Tests\Valid\Events\EmailChanged;
use Patchlevel\EventSourcingPsalmPlugin\Tests\Valid\Events\EmailRemoved;
use Patchlevel\EventSourcingPsalmPlugin\Tests\Valid\Events\EmailVerified;

/**
 * Private apply methods only work if the class uses the trait itself.
 *
 * @api
 */
#[SuppressMissingApply([EmailRemoved::class])]
final class Mailbox implements AggregateRoot
{
    use AggregateRootAttributeBehaviour;

    #[Id]
    private Uuid $id;
    private string $name;
    private string $email = '';
    private bool $verified = false;

    public static function create(Uuid $id, string $name): self
    {
        $self = new self();
        $self->recordThat(new ProfileCreated($id, $name));

        return $self;
    }

    public function changeEmail(string $email): void
    {
        if ($email === $this->email && $this->verified) {
            return;
        }

        $this->recordThat(new EmailChanged($email));
        $this->recordThat(new EmailVerified());
    }

    public function removeEmail(): void
    {
        $this->recordThat(new EmailRemoved());
    }

    /** An event of an unknown class may have an apply method in the end. */
    public function record(object $event): void
    {
        $this->recordThat($event);
    }

    public function name(): string
    {
        return $this->name;
    }

    #[Apply]
    private function applyProfileCreated(ProfileCreated $event): void
    {
        $this->id = $event->id;
        $this->name = $event->name;
    }

    #[Apply(EmailChanged::class)]
    #[Apply(EmailVerified::class)]
    private function applyEmail(EmailChanged|EmailVerified $event): void
    {
        if ($event instanceof EmailChanged) {
            $this->email = $event->email;

            return;
        }

        $this->verified = $event->verified;
    }
}
