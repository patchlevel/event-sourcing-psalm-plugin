<?php

declare(strict_types=1);

namespace Patchlevel\EventSourcingPsalmPlugin\Tests\Valid;

use Patchlevel\EventSourcing\Attribute\OnFailed;
use Patchlevel\EventSourcing\Attribute\Projector;
use Patchlevel\EventSourcing\Attribute\Setup;
use Patchlevel\EventSourcing\Attribute\Subscribe;
use Patchlevel\EventSourcing\Attribute\Teardown;
use Patchlevel\EventSourcing\Message\Message;
use Patchlevel\EventSourcingPsalmPlugin\Tests\Valid\Events\EmailChanged;
use Patchlevel\EventSourcingPsalmPlugin\Tests\Valid\Events\EmailRemoved;
use Throwable;

/** @api */
#[Projector('inbox')]
final class InboxProjector
{
    /** @var list<string> */
    public array $emails = [];

    #[Setup]
    public function setup(): void
    {
        $this->emails = [];
    }

    #[Teardown]
    public function teardown(): void
    {
        $this->emails = [];
    }

    #[OnFailed]
    public function failed(Message $message, Throwable $error): void
    {
        $this->emails[] = $message->event()::class . $error->getMessage();
    }

    #[Subscribe(EmailChanged::class)]
    public function onEmailChanged(EmailChanged|null $event, Message $message): void
    {
        $this->emails[] = $event->email ?? $message->event()->email;
    }

    #[Subscribe(EmailRemoved::class)]
    public function onEmailRemoved(EmailRemoved $event): void
    {
        $this->emails = [$event::class];
    }
}
