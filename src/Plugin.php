<?php

declare(strict_types=1);

namespace Patchlevel\EventSourcingPsalmPlugin;

use Override;
use Psalm\Plugin\PluginEntryPointInterface;
use Psalm\Plugin\RegistrationInterface;
use SimpleXMLElement;

use function class_exists;

final class Plugin implements PluginEntryPointInterface
{
    #[Override]
    public function __invoke(RegistrationInterface $registration, SimpleXMLElement|null $config = null): void
    {
        class_exists(SuppressAggregateRoot::class);
        $registration->registerHooksFromClass(SuppressAggregateRoot::class);

        class_exists(SubscribeAttribute::class);
        $registration->registerHooksFromClass(SubscribeAttribute::class);

        class_exists(MarkEntryPoints::class);
        $registration->registerHooksFromClass(MarkEntryPoints::class);

        class_exists(DontWriteStateWhenNotApplying::class);
        $registration->registerHooksFromClass(DontWriteStateWhenNotApplying::class);

        class_exists(UnusedProperty::class);
        $registration->registerHooksFromClass(UnusedProperty::class);

        class_exists(DontRecordWhenApplying::class);
        $registration->registerHooksFromClass(DontRecordWhenApplying::class);
    }
}
