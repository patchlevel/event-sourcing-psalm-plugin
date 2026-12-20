<?php

declare(strict_types=1);

namespace Patchlevel\EventSourcingPsalmPlugin\Tests\Invalid;

use Patchlevel\EventSourcing\Attribute\Cleanup;
use Patchlevel\EventSourcing\Attribute\Projector;
use Patchlevel\EventSourcing\Attribute\Setup;
use Patchlevel\EventSourcing\Attribute\Subscribe;
use Patchlevel\EventSourcing\Attribute\Teardown;
use Patchlevel\EventSourcingPsalmPlugin\Tests\Valid\Events\EmailChanged;
use Patchlevel\EventSourcingPsalmPlugin\Tests\Valid\Events\EmailRemoved;
use Patchlevel\EventSourcingPsalmPlugin\Tests\Valid\Events\EmailVerified;

/** @api */
#[Projector('invalid_inbox')]
final class InboxProjector
{
    /** @var list<string> */
    public array $emails = [];

    #[Setup]
    public function setup(): void
    {
        $this->emails = [];
    }

    #[Setup]
    public function setupAgain(): void
    {
        $this->emails = [];
    }

    #[Teardown]
    public function teardown(): void
    {
        $this->emails = [];
    }

    /** @return list<object> */
    #[Cleanup]
    public function cleanup(): array
    {
        return [];
    }

    #[Subscribe(EmailChanged::class)]
    public function onEmailChanged(EmailChanged $event): void
    {
        $this->emails[] = $event->email;
    }

    #[Subscribe(EmailChanged::class)]
    public function onEmailChangedAgain(EmailChanged $event): void
    {
        $this->emails[] = $event->email;
    }

    #[Subscribe(EmailRemoved::class)]
    protected function notPublic(EmailRemoved $event): void
    {
        $this->emails[] = $event::class;
    }

    /** @param EmailVerified $event */
    #[Subscribe(EmailVerified::class)]
    public function withoutType($event): void
    {
        $this->emails[] = $event::class;
    }

    #[Subscribe(Subscribe::ALL)]
    public function withUnion(EmailChanged|EmailRemoved $event): void
    {
        $this->emails[] = $event::class;
    }
}
