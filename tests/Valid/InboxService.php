<?php

declare(strict_types=1);

namespace Patchlevel\EventSourcingPsalmPlugin\Tests\Valid;

use Patchlevel\EventSourcing\Attribute\Answer;
use Patchlevel\EventSourcing\Attribute\Handle;
use Patchlevel\EventSourcingPsalmPlugin\Tests\Valid\Command\ChangeEmail;
use Patchlevel\EventSourcingPsalmPlugin\Tests\Valid\Command\RemoveEmail;
use Patchlevel\EventSourcingPsalmPlugin\Tests\Valid\Query\CountEmails;
use Patchlevel\EventSourcingPsalmPlugin\Tests\Valid\Query\EmailQuery;
use Patchlevel\EventSourcingPsalmPlugin\Tests\Valid\Query\GetEmail;

/** @api */
final class InboxService
{
    /** @var array<string, string> */
    private array $emails = [];

    #[Handle]
    public function changeOrRemove(ChangeEmail|RemoveEmail $command, bool $force = false): void
    {
        if ($command instanceof RemoveEmail) {
            unset($this->emails[$command->id]);

            return;
        }

        if (!$force && $command->email === '') {
            return;
        }

        $this->emails[$command->id->toString()] = $command->email;
    }

    /** A command is also matched by its interfaces. */
    #[Handle]
    public function handleQueryAsCommand(EmailQuery $command): void
    {
        $this->emails[$command::class] = '';
    }

    /** The Symfony bundle also matches a query by its interfaces. */
    #[Answer]
    public function queryName(EmailQuery $query): string
    {
        return $query::class;
    }

    #[Answer]
    public function email(GetEmail $query): string
    {
        return $this->emails[$query->id] ?? '';
    }

    #[Answer(CountEmails::class)]
    public function count(): int
    {
        return count($this->emails);
    }
}
