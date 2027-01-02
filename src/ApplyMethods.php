<?php

declare(strict_types=1);

namespace Patchlevel\EventSourcingPsalmPlugin;

use Patchlevel\EventSourcing\Aggregate\AggregateRootAttributeBehaviour;
use Patchlevel\EventSourcing\Attribute\Apply;
use Patchlevel\EventSourcing\Attribute\ChildAggregate;
use Psalm\Codebase;
use Psalm\Internal\Analyzer\ClassLikeAnalyzer;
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
use function array_unique;
use function array_values;
use function count;
use function in_array;
use function sprintf;
use function strtolower;

/**
 * Finds the apply methods of an aggregate the same way the library does at runtime.
 *
 * @internal
 */
final class ApplyMethods
{
    /** @var array<lowercase-string, true> event class => true */
    public array $events = [];

    /** @var list<array{string, MethodStorage, ClassLikeStorage}> message, method, declaring class */
    public array $errors = [];

    private function __construct()
    {
    }

    /** Aggregate roots that look up their apply methods by attribute. */
    public static function supports(Codebase $codebase, string $class): bool
    {
        return self::host($codebase, $class, false) !== null;
    }

    /**
     * The class that uses the trait of the library, its apply() method calls the apply methods.
     *
     * @psalm-suppress InternalMethod,InternalProperty there is no public way to get the storage of a class
     */
    private static function host(Codebase $codebase, string $class, bool $allowAbstract = true): string|null
    {
        if (!$codebase->classExists($class) || !Aggregates::isAggregateRoot($codebase, $class)) {
            return null;
        }

        $storage = $codebase->classlike_storage_provider->get($class);

        if ($storage->abstract && !$allowAbstract) {
            return null;
        }

        foreach ([$storage->name, ...$storage->parent_classes] as $ancestor) {
            if (!$codebase->classlike_storage_provider->has($ancestor)) {
                continue;
            }

            $traits = $codebase->classlike_storage_provider->get($ancestor)->used_traits;

            if (in_array(AggregateRootAttributeBehaviour::class, $traits, true)) {
                return $codebase->classlike_storage_provider->get($ancestor)->name;
            }
        }

        return null;
    }

    /** @psalm-suppress InternalClass there is no public constant for the visibility of a method */
    public static function of(Codebase $codebase, string $aggregate): self
    {
        $self = new self();

        /** @var array<lowercase-string, string> $methodsByEvent */
        $methodsByEvent = [];

        $host = self::host($codebase, $aggregate);

        foreach (self::methods($codebase, $aggregate) as [$path, $method, $declaringClass, $appearingClass, $isChild]) {
            $eventClasses = [];
            $empty = 0;
            $explicit = 0;

            foreach ($method->attributes as $attribute) {
                if ($attribute->fq_class_name !== Apply::class) {
                    continue;
                }

                $argument = $attribute->args[0]->type ?? null;
                $isNull = $argument instanceof Union && $argument->isNull();

                if ($argument !== null && !$isNull) {
                    $explicit++;

                    if ($argument instanceof Union) {
                        foreach ($argument->getAtomicTypes() as $atomic) {
                            if (!($atomic instanceof TLiteralClassString) && !($atomic instanceof TLiteralString)) {
                                continue;
                            }

                            $eventClasses[] = $atomic->value;
                        }
                    }

                    continue;
                }

                $empty++;

                if ($empty > 1) {
                    continue;
                }

                $types = self::parameterClasses($method);

                if ($types === null) {
                    $self->errors[] = [
                        sprintf(
                            'Apply method %s() needs a class as the type of its first parameter '
                            . 'or the event class in the #[Apply] attribute.',
                            $path,
                        ),
                        $method,
                        $declaringClass,
                    ];

                    continue;
                }

                $eventClasses = [...$eventClasses, ...$types];
            }

            if ($empty + $explicit === 0) {
                continue;
            }

            if ($isChild && $method->visibility !== ClassLikeAnalyzer::VISIBILITY_PUBLIC) {
                $self->errors[] = [
                    sprintf(
                        'Apply method %s() of the child aggregate has to be public, the aggregate root calls it.',
                        $path,
                    ),
                    $method,
                    $declaringClass,
                ];
            }

            if (
                !$isChild
                && $method->visibility === ClassLikeAnalyzer::VISIBILITY_PRIVATE
                && $host !== null
                && strtolower($appearingClass) !== strtolower($host)
            ) {
                $self->errors[] = [
                    sprintf('Apply method %s() is private, but it is called from %s. Make it protected.', $path, $host),
                    $method,
                    $declaringClass,
                ];
            }

            if ($empty > 1) {
                $self->errors[] = [
                    sprintf('Apply method %s() has more than one #[Apply] attribute without an event class.', $path),
                    $method,
                    $declaringClass,
                ];
            }

            if ($empty > 0 && $explicit > 0) {
                $self->errors[] = [
                    sprintf('Apply method %s() mixes #[Apply] attributes with and without an event class.', $path),
                    $method,
                    $declaringClass,
                ];
            }

            foreach ($empty > 0 ? array_unique($eventClasses) : $eventClasses as $eventClass) {
                if (!$codebase->classExists($eventClass)) {
                    $self->errors[] = [
                        sprintf('Apply method %s() applies %s, which is not a class.', $path, $eventClass),
                        $method,
                        $declaringClass,
                    ];

                    continue;
                }

                $key = strtolower($eventClass);

                if (array_key_exists($key, $methodsByEvent)) {
                    $self->errors[] = [
                        sprintf(
                            'Event %s is applied by %s() and %s(), only one apply method per event is allowed.',
                            $eventClass,
                            $methodsByEvent[$key],
                            $path,
                        ),
                        $method,
                        $declaringClass,
                    ];

                    continue;
                }

                $methodsByEvent[$key] = $path;
                $self->events[$key] = true;
            }
        }

        return $self;
    }

    /**
     * @return list<array{string, MethodStorage, ClassLikeStorage, string, bool}> path, method, declaring class,
     *                                                                        appearing class, whether it is a child
     *
     * @psalm-suppress InternalMethod,InternalProperty there is no public way to get the storage of a class
     */
    private static function methods(Codebase $codebase, string $class, string $prefix = ''): array
    {
        $provider = $codebase->classlike_storage_provider;

        if (!$provider->has($class)) {
            return [];
        }

        $storage = $provider->get($class);
        $methods = [];

        foreach ($storage->declaring_method_ids as $name => $methodId) {
            if (!$provider->has($methodId->fq_class_name)) {
                continue;
            }

            $declaringClass = $provider->get($methodId->fq_class_name);
            $method = $declaringClass->methods[$methodId->method_name] ?? null;

            if ($method === null) {
                continue;
            }

            $methods[] = [
                $prefix . ($method->cased_name ?? $methodId->method_name),
                $method,
                $declaringClass,
                ($storage->appearing_method_ids[$name] ?? $methodId)->fq_class_name,
                $prefix !== '',
            ];
        }

        if ($prefix !== '') {
            return $methods;
        }

        foreach ($storage->declaring_property_ids as $name => $declaringClass) {
            $property = $provider->has($declaringClass)
                ? $provider->get($declaringClass)->properties[$name] ?? null
                : null;

            if ($property === null) {
                continue;
            }

            foreach ($property->attributes as $attribute) {
                if ($attribute->fq_class_name !== ChildAggregate::class) {
                    continue;
                }

                foreach ($property->signature_type?->getAtomicTypes() ?? [] as $atomic) {
                    if (!($atomic instanceof TNamedObject)) {
                        continue;
                    }

                    $methods = [...$methods, ...self::methods($codebase, $atomic->value, $name . '.')];
                }
            }
        }

        return $methods;
    }

    /** @return list<string>|null null if the parameter has no type that names classes */
    private static function parameterClasses(MethodStorage $method): array|null
    {
        $type = ($method->params[0] ?? null)?->signature_type;

        if ($type === null) {
            return null;
        }

        $atomics = array_values($type->getAtomicTypes());

        // a class that may be null is still a single named type, the library reads the class from it
        if (count($atomics) === 2 && $type->isNullable()) {
            $atomics = array_filter($atomics, static fn (Atomic $atomic): bool => !$atomic instanceof TNull);
        }

        $classes = [];

        foreach ($atomics as $atomic) {
            if ($atomic instanceof TNamedObject && $atomic->extra_types === []) {
                $classes[] = $atomic->value;

                continue;
            }

            if (!($atomic instanceof TNull)) {
                return null;
            }

            $classes[] = 'null';
        }

        return $classes;
    }
}
