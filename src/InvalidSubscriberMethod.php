<?php

declare(strict_types=1);

namespace Patchlevel\EventSourcingPsalmPlugin;

use Override;
use Patchlevel\EventSourcing\Attribute\Setup;
use Patchlevel\EventSourcing\Attribute\Subscribe;
use Patchlevel\EventSourcing\Attribute\Subscriber;
use Patchlevel\EventSourcing\Attribute\Teardown;
use Patchlevel\EventSourcingPsalmPlugin\Issue\InvalidSubscriber;
use Psalm\Codebase;
use Psalm\CodeLocation;
use Psalm\Internal\Analyzer\ClassLikeAnalyzer;
use Psalm\Internal\Scanner\UnresolvedConstant\ClassConstant;
use Psalm\IssueBuffer;
use Psalm\Plugin\EventHandler\AfterClassLikeAnalysisInterface;
use Psalm\Plugin\EventHandler\Event\AfterClassLikeAnalysisEvent;
use Psalm\Storage\ClassLikeStorage;
use Psalm\Storage\MethodStorage;
use Psalm\Type\Atomic;
use Psalm\Type\Atomic\TLiteralClassString;
use Psalm\Type\Atomic\TLiteralString;
use Psalm\Type\Atomic\TNamedObject;
use Psalm\Type\Atomic\TNull;
use Psalm\Type\Union;

use function array_filter;
use function array_key_exists;
use function array_values;
use function count;
use function sprintf;

/** Checks subscribers, projectors and processors the same way the library does when it reads their methods. */
final class InvalidSubscriberMethod implements AfterClassLikeAnalysisInterface
{
    // these attributes do not exist in every supported version of the library
    private const ON_FAILED = 'Patchlevel\EventSourcing\Attribute\OnFailed';
    private const CLEANUP = 'Patchlevel\EventSourcing\Attribute\Cleanup';

    private const LIFECYCLE = [
        Setup::class => '#[Setup]',
        Teardown::class => '#[Teardown]',
        self::ON_FAILED => '#[OnFailed]',
        self::CLEANUP => '#[Cleanup]',
    ];

    /**
     * @psalm-suppress InternalMethod,InternalProperty there is no public way to get the storage of a class
     * @psalm-suppress InternalClass there is no public constant for the visibility of a method
     */
    #[Override]
    public static function afterStatementAnalysis(AfterClassLikeAnalysisEvent $event): bool|null
    {
        $storage = $event->getClasslikeStorage();
        $codebase = $event->getCodebase();

        if ($storage->abstract || !self::isSubscriber($codebase, $storage) || $storage->location === null) {
            return null;
        }

        /** @var list<array{string, MethodStorage|null, CodeLocation}> $found */
        $found = [];
        /** @var array<string, string> $subscribed event => method */
        $subscribed = [];
        /** @var array<string, string> $lifecycle attribute => method */
        $lifecycle = [];

        foreach ($storage->declaring_method_ids as $methodId) {
            $provider = $codebase->classlike_storage_provider;
            $method = $provider->has($methodId->fq_class_name)
                ? $provider->get($methodId->fq_class_name)->methods[$methodId->method_name] ?? null
                : null;

            if ($method === null) {
                continue;
            }

            $name = $method->cased_name ?? $methodId->method_name;
            // a method of another class is reported at the subscriber, the mistake may only exist there
            $location = $methodId->fq_class_name === $storage->name && $method->location !== null
                ? $method->location
                : $storage->location;
            $isCalled = false;
            $subscribes = false;

            foreach ($method->attributes as $attribute) {
                if ($attribute->fq_class_name === Subscribe::class) {
                    $isCalled = true;
                    $subscribes = true;

                    foreach (self::strings($attribute->args[0]->type ?? null) as $eventClass) {
                        if (array_key_exists($eventClass, $subscribed)) {
                            $found[] = [
                                sprintf(
                                    'Event %s is subscribed by %s() and %s(), '
                                    . 'a subscriber can only listen once to an event.',
                                    $eventClass,
                                    $subscribed[$eventClass],
                                    $name,
                                ),
                                $method,
                                $location,
                            ];

                            continue;
                        }

                        $subscribed[$eventClass] = $name;
                    }

                    continue;
                }

                $label = self::LIFECYCLE[$attribute->fq_class_name] ?? null;

                if ($label === null) {
                    continue;
                }

                $isCalled = true;

                if (array_key_exists($label, $lifecycle)) {
                    $found[] = [
                        sprintf(
                            '%s is used on %s() and %s(), only one method is allowed.',
                            $label,
                            $lifecycle[$label],
                            $name,
                        ),
                        $method,
                        $location,
                    ];

                    continue;
                }

                $lifecycle[$label] = $name;
            }

            if (!$isCalled) {
                continue;
            }

            if ($method->visibility !== ClassLikeAnalyzer::VISIBILITY_PUBLIC) {
                $found[] = [
                    sprintf('Subscriber method %s() has to be public, the library calls it.', $name),
                    $method,
                    $location,
                ];
            }

            if (!$subscribes) {
                continue;
            }

            foreach (self::unsupportedParameters($method, $name) as $message) {
                $found[] = [$message, $method, $location];
            }
        }

        if (array_key_exists(Subscribe::ALL, $subscribed) && count($subscribed) > 1) {
            $found[] = [
                'The subscriber subscribes single events and all events, only one of both is allowed.',
                null,
                $storage->location,
            ];
        }

        if (array_key_exists('#[Teardown]', $lifecycle) && array_key_exists('#[Cleanup]', $lifecycle)) {
            $found[] = [
                sprintf(
                    '#[Teardown] on %s() and #[Cleanup] on %s() cannot be used together.',
                    $lifecycle['#[Teardown]'],
                    $lifecycle['#[Cleanup]'],
                ),
                null,
                $storage->location,
            ];
        }

        foreach ($found as [$message, $method, $location]) {
            IssueBuffer::maybeAdd(
                new InvalidSubscriber($message, $location),
                [...$storage->suppressed_issues, ...($method->suppressed_issues ?? [])],
            );
        }

        return null;
    }

    /** The library reads the attribute from the class itself, also if it is a child of the attribute. */
    private static function isSubscriber(Codebase $codebase, ClassLikeStorage $storage): bool
    {
        foreach ($storage->attributes as $attribute) {
            $name = $attribute->fq_class_name;

            if ($name === Subscriber::class) {
                return true;
            }

            if ($codebase->classExists($name) && $codebase->classExtends($name, Subscriber::class)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     *
     * @psalm-suppress InternalClass,InternalProperty a class constant in an attribute is not resolved by Psalm
     */
    private static function strings(mixed $type): array
    {
        if ($type instanceof ClassConstant && $type->fqcln === Subscribe::class && $type->name === 'ALL') {
            return [Subscribe::ALL];
        }

        $strings = [];

        foreach ($type instanceof Union ? $type->getAtomicTypes() : [] as $atomic) {
            if (!($atomic instanceof TLiteralClassString) && !($atomic instanceof TLiteralString)) {
                continue;
            }

            $strings[] = $atomic->value;
        }

        return $strings;
    }

    /** @return list<string> */
    private static function unsupportedParameters(MethodStorage $method, string $name): array
    {
        $messages = [];

        foreach ($method->params as $parameter) {
            if ($parameter->signature_type === null) {
                $messages[] = sprintf('Parameter $%s of subscriber method %s() needs a type.', $parameter->name, $name);

                continue;
            }

            // a type that may be null is still a single named type
            $atomics = array_values(array_filter(
                $parameter->signature_type->getAtomicTypes(),
                static fn (Atomic $atomic): bool => !$atomic instanceof TNull,
            ));

            $first = $atomics[0] ?? null;
            $isIntersection = $first instanceof TNamedObject && $first->extra_types !== [];

            if (count($atomics) <= 1 && !$isIntersection) {
                continue;
            }

            $messages[] = sprintf(
                'Parameter $%s of subscriber method %s() must not have a union or intersection type.',
                $parameter->name,
                $name,
            );
        }

        return $messages;
    }
}
