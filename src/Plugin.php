<?php

declare(strict_types=1);

namespace Patchlevel\EventSourcingPsalmPlugin;

use Override;
use Psalm\Plugin\PluginEntryPointInterface;
use Psalm\Plugin\RegistrationInterface;
use SimpleXMLElement;

use function class_exists;
use function in_array;
use function strtolower;
use function trim;

final class Plugin implements PluginEntryPointInterface
{
    /** Every feature can be turned off by its name in the configuration of the plugin. */
    private const FEATURES = [
        'propertyInitialization' => SuppressAggregateRoot::class,
        'subscribeMessageType' => SubscribeAttribute::class,
        'applyMethodUsage' => MarkEntryPoints::class,
        'noStateWriteWhenNotApplying' => DontWriteStateWhenNotApplying::class,
        'unusedProperty' => UnusedProperty::class,
        'noRecordThatWhenApplying' => DontRecordWhenApplying::class,
        'missingApply' => MissingApplyMethod::class,
        'invalidApply' => InvalidApplyMethod::class,
        'invalidHandler' => InvalidHandlerMethod::class,
        'invalidSubscriber' => InvalidSubscriberMethod::class,
    ];

    #[Override]
    public function __invoke(RegistrationInterface $registration, SimpleXMLElement|null $config = null): void
    {
        foreach (self::FEATURES as $name => $hooks) {
            if ($config !== null && in_array(strtolower(trim((string)$config->{$name})), ['false', '0'], true)) {
                continue;
            }

            class_exists($hooks);
            $registration->registerHooksFromClass($hooks);
        }
    }
}
