<?php

declare(strict_types=1);

namespace Patchlevel\EventSourcingPsalmPlugin\Tests\Invalid;

use Patchlevel\EventSourcingPsalmPlugin\Tests\Valid\NameChanged;

trait RecordingHelper
{
    public function traitHiddenRecordThat(NameChanged $event): void
    {
        $this->recordThat(new NameChanged($event->name));
    }
}
