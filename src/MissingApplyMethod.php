<?php

declare(strict_types=1);

namespace Patchlevel\EventSourcingPsalmPlugin;

use Override;
use Patchlevel\EventSourcing\Attribute\SuppressMissingApply;
use Patchlevel\EventSourcingPsalmPlugin\Issue\MissingApply;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use Psalm\Codebase;
use Psalm\CodeLocation;
use Psalm\IssueBuffer;
use Psalm\Plugin\EventHandler\AfterMethodCallAnalysisInterface;
use Psalm\Plugin\EventHandler\Event\AfterMethodCallAnalysisEvent;
use Psalm\Storage\ClassLikeStorage;
use Psalm\Type\Atomic\TKeyedArray;
use Psalm\Type\Atomic\TLiteralClassString;
use Psalm\Type\Atomic\TLiteralString;
use Psalm\Type\Atomic\TNamedObject;
use Psalm\Type\Union;

use function array_key_exists;
use function array_values;
use function count;
use function in_array;
use function sprintf;
use function strtolower;

final class MissingApplyMethod implements AfterMethodCallAnalysisInterface
{
    private const SHARED_APPLY_CONTEXT = 'Patchlevel\EventSourcing\Attribute\SharedApplyContext';

    /** @psalm-suppress InternalMethod,InternalProperty there is no public way to get the storage of a class */
    #[Override]
    public static function afterMethodCallAnalysis(AfterMethodCallAnalysisEvent $event): void
    {
        $expr = $event->getExpr();

        if (
            !$expr instanceof MethodCall
            || !$expr->name instanceof Identifier
            || $expr->name->toLowerString() !== 'recordthat'
        ) {
            return;
        }

        $argument = $expr->args[0] ?? null;

        if (!$argument instanceof Arg) {
            return;
        }

        $codebase = $event->getCodebase();
        $source = $event->getStatementsSource();
        $types = $source->getNodeTypeProvider();

        $aggregate = self::onlyClass($types->getType($expr->var));
        $eventClass = self::onlyClass($types->getType($argument->value));

        if ($aggregate === null || $eventClass === null || !ApplyMethods::supports($codebase, $aggregate)) {
            return;
        }

        if (!$codebase->classlike_storage_provider->has($eventClass)) {
            return;
        }

        // apply methods are looked up by the exact class, so the class of the event has to be certain
        $isExact = $argument->value instanceof New_ && $argument->value->class instanceof Name;

        if (!$isExact && !$codebase->classlike_storage_provider->get($eventClass)->final) {
            return;
        }

        $storage = $codebase->classlike_storage_provider->get($aggregate);
        $applied = self::appliedEvents($codebase, $storage);

        if ($applied === null || array_key_exists(strtolower($eventClass), $applied)) {
            return;
        }

        IssueBuffer::maybeAdd(
            new MissingApply(
                sprintf(
                    'Aggregate %s records %s, but has no #[Apply] method for this event.',
                    $storage->name,
                    $eventClass,
                ),
                new CodeLocation($source, $expr),
            ),
            $source->getSuppressedIssues(),
        );
    }

    private static function onlyClass(Union|null $type): string|null
    {
        $atomics = $type?->getAtomicTypes() ?? [];

        if (count($atomics) !== 1) {
            return null;
        }

        foreach ($atomics as $atomic) {
            if ($atomic instanceof TNamedObject && $atomic->extra_types === []) {
                return $atomic->value;
            }
        }

        return null;
    }

    /** @return array<lowercase-string, true>|null null if every event is allowed */
    private static function appliedEvents(Codebase $codebase, ClassLikeStorage $aggregate): array|null
    {
        $events = ApplyMethods::of($codebase, $aggregate->name)->events;

        foreach ($aggregate->attributes as $attribute) {
            if (!in_array($attribute->fq_class_name, [SuppressMissingApply::class, self::SHARED_APPLY_CONTEXT], true)) {
                continue;
            }

            $classes = self::classList($attribute->args[0]->type ?? null);

            if ($attribute->fq_class_name === SuppressMissingApply::class) {
                if ($classes === null) {
                    return null;
                }

                foreach ($classes as $class) {
                    $events[strtolower($class)] = true;
                }

                continue;
            }

            foreach ($classes ?? [] as $class) {
                $events += ApplyMethods::of($codebase, $class)->events;
            }
        }

        return $events;
    }

    /** @return list<string>|null null if the argument is not a list of classes */
    private static function classList(mixed $type): array|null
    {
        $atomics = $type instanceof Union ? array_values($type->getAtomicTypes()) : [];
        $list = $atomics[0] ?? null;

        if (count($atomics) !== 1 || !$list instanceof TKeyedArray) {
            return null;
        }

        $classes = [];

        foreach ($list->properties as $property) {
            foreach ($property->getAtomicTypes() as $atomic) {
                if (!($atomic instanceof TLiteralClassString) && !($atomic instanceof TLiteralString)) {
                    return null;
                }

                $classes[] = $atomic->value;
            }
        }

        return $classes;
    }
}
