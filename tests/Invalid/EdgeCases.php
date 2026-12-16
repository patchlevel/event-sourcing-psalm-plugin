<?php

namespace Patchlevel\EventSourcingPsalmPlugin\Tests\Invalid;

use Patchlevel\EventSourcing\Aggregate\BasicAggregateRoot;
use Patchlevel\EventSourcing\Attribute\Apply;
use Patchlevel\EventSourcingPsalmPlugin\Tests\Valid\NameChanged;

/** @api */
final class EdgeCaseState
{
    public string $name = '';
}

/** @api */
final class EdgeCases extends BasicAggregateRoot
{
    public string $name = '';
    /** @psalm-suppress UnusedAggregateProperty */
    public string $quiet;
    public ?EdgeCaseState $plain = null;

    public function closure(): \Closure
    {
        return function (): void {
            $this->name = 'invalid closure';
        };
    }

    public function other(EdgeCaseState $p, self $o, EdgeCaseState|self $u): void
    {
        $p->name = 'ok';
        $o->name = 'invalid other instance';
        $u->name = 'ok union';
        if ($this->plain !== null) {
            $this->plain->name = 'ok nested';
        }

        /** @psalm-suppress StateWriteOutsideApply */
        $this->name = 'ok suppressed';
    }

    protected function hook(): void
    {
        $this->recordThat(new NameChanged('x'));
    }

    private function loopA(int $i): void
    {
        if ($i > 0) {
            $this->loopB($i - 1);
        }
    }

    private function loopB(int $i): void
    {
        $this->loopA($i);
    }

    #[Apply]
    protected function applyNameChanged(NameChanged $e): void
    {
        $this->loopA(3);
        (function (): void {
            $this->recordThat(new NameChanged('invalid closure'));
        })();
        (function () use ($e): void {
            $this->name = $e->name;
        })();
        $this->hook();
    }
}
