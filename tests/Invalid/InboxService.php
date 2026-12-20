<?php

declare(strict_types=1);

namespace Patchlevel\EventSourcingPsalmPlugin\Tests\Invalid;

use Patchlevel\EventSourcing\Attribute\Answer;
use Patchlevel\EventSourcing\Attribute\Handle;
use Patchlevel\EventSourcingPsalmPlugin\Tests\Valid\Command\ChangeEmail;
use Patchlevel\EventSourcingPsalmPlugin\Tests\Valid\Command\RemoveEmail;
use Patchlevel\EventSourcingPsalmPlugin\Tests\Valid\Query\GetEmail;

/** @api */
final class InboxService
{
    /** @var list<string> */
    public array $log = [];

    #[Handle]
    public function withoutParameter(): void
    {
        $this->log[] = 'none';
    }

    #[Handle]
    public function withNullable(ChangeEmail|null $command): void
    {
        $this->log[] = $command->email ?? '';
    }

    #[Handle]
    public function withObject(object $command): void
    {
        $this->log[] = $command::class;
    }

    #[Handle]
    public function withSelf(self $command): void
    {
        $this->log = $command->log;
    }

    #[Handle]
    protected function notPublic(RemoveEmail $command): void
    {
        $this->log[] = $command->id;
    }

    #[Handle]
    public function withSecondParameter(ChangeEmail $command, string $prefix): void
    {
        $this->log[] = $prefix . $command->email;
    }

    #[Answer]
    public function withUnion(GetEmail|RemoveEmail $query): string
    {
        return $query->id;
    }

    #[Answer]
    private function privateAnswer(GetEmail $query): string
    {
        return $query->id;
    }
}
