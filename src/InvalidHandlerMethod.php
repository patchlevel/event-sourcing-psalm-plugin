<?php

declare(strict_types=1);

namespace Patchlevel\EventSourcingPsalmPlugin;

use Override;
use Patchlevel\EventSourcing\Aggregate\AggregateRoot;
use Patchlevel\EventSourcing\Aggregate\AggregateRootId;
use Patchlevel\EventSourcing\Attribute\Id;
use Patchlevel\EventSourcingPsalmPlugin\Issue\InvalidHandler;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\ClassMethod;
use Psalm\Codebase;
use Psalm\Internal\Analyzer\ClassLikeAnalyzer;
use Psalm\IssueBuffer;
use Psalm\Plugin\EventHandler\AfterClassLikeAnalysisInterface;
use Psalm\Plugin\EventHandler\Event\AfterClassLikeAnalysisEvent;
use Psalm\Storage\AttributeStorage;
use Psalm\Storage\FunctionLikeParameter;
use Psalm\Storage\MethodStorage;
use Psalm\Type\Atomic\TLiteralClassString;
use Psalm\Type\Atomic\TLiteralString;
use Psalm\Type\Atomic\TMixed;
use Psalm\Type\Atomic\TNamedObject;
use Psalm\Type\Atomic\TObject;
use Psalm\Type\Union;

use function array_slice;
use function array_values;
use function count;
use function sprintf;

/** Checks the methods the command bus and the query bus call, the same way the library does at runtime. */
final class InvalidHandlerMethod implements AfterClassLikeAnalysisInterface
{
    // these attributes do not exist in every supported version of the library
    private const HANDLE = 'Patchlevel\EventSourcing\Attribute\Handle';
    private const ANSWER = 'Patchlevel\EventSourcing\Attribute\Answer';
    private const INJECT = 'Patchlevel\EventSourcing\Attribute\Inject';
    private const AUTOWIRE = 'Symfony\Component\DependencyInjection\Attribute\Autowire';

    #[Override]
    public static function afterStatementAnalysis(AfterClassLikeAnalysisEvent $event): bool|null
    {
        $storage = $event->getClasslikeStorage();
        $codebase = $event->getCodebase();
        $isAggregate = Aggregates::isAggregateRoot($codebase, $storage->name);

        foreach ($event->getStmt()->getMethods() as $methodNode) {
            $method = $storage->methods[$methodNode->name->toLowerString()] ?? null;

            if ($method?->location === null) {
                continue;
            }

            $messages = [];
            $handles = self::attributes($method->attributes, self::HANDLE);
            $answers = self::attributes($method->attributes, self::ANSWER);

            if ($handles !== []) {
                $messages = self::checkCommandHandler($codebase, $isAggregate, $method, $methodNode, $handles);
            }

            if ($answers !== []) {
                // the library only reads the first attribute
                $messages = [...$messages, ...self::checkQueryHandler($method, $methodNode, $answers[0])];
            }

            foreach ($messages as $message) {
                IssueBuffer::maybeAdd(
                    new InvalidHandler($message, $method->location),
                    [...$storage->suppressed_issues, ...$method->suppressed_issues],
                );
            }
        }

        return null;
    }

    /**
     * @param non-empty-list<AttributeStorage> $handles
     *
     * @return list<string>
     */
    private static function checkCommandHandler(
        Codebase $codebase,
        bool $isAggregate,
        MethodStorage $method,
        ClassMethod $methodNode,
        array $handles,
    ): array {
        $name = $method->cased_name ?? '';
        $messages = [];
        $commands = [];

        foreach ($handles as $handle) {
            $explicit = self::classArgument($handle);

            if ($explicit !== null) {
                $commands = [...$commands, ...$explicit];

                continue;
            }

            $classes = self::firstParameterClasses($method, $methodNode, true);

            if ($classes === null) {
                $messages[] = sprintf(
                    'Command handler %s() needs a class or a union of classes as the type of its first parameter '
                    . 'or the command class in the #[Handle] attribute.',
                    $name,
                );

                continue;
            }

            $commands = [...$commands, ...$classes];
        }

        if (!$isAggregate) {
            return [...$messages, ...self::checkServiceMethod('Command handler', 'command', $method)];
        }

        if ($method->is_static) {
            $returnType = $method->signature_return_type ?? $method->return_type;

            if ($returnType !== null && !self::canBe($codebase, $returnType, AggregateRoot::class)) {
                $messages[] = sprintf('Static command handler %s() has to return the aggregate it creates.', $name);
            }
        } else {
            foreach ($commands as $command) {
                $message = self::checkCommandId($codebase, $command, $name);

                if ($message === null) {
                    continue;
                }

                $messages[] = $message;
            }
        }

        foreach (array_slice($method->params, 1) as $parameter) {
            if (self::attributes($parameter->attributes, self::INJECT) !== []) {
                continue;
            }

            if (self::isAutowired($codebase, $parameter)) {
                continue;
            }

            if (self::classes($parameter->signature_type, false) !== null) {
                continue;
            }

            $messages[] = sprintf(
                'Parameter $%s of command handler %s() needs a class as its type or the #[Inject] attribute, '
                . 'it is filled with a service.',
                $parameter->name,
                $name,
            );
        }

        return $messages;
    }

    /**
     * The aggregate of a handler that is not static is loaded by the id of the command.
     *
     * @psalm-suppress InternalMethod,InternalProperty there is no public way to get the storage of a class
     */
    private static function checkCommandId(Codebase $codebase, string $command, string $method): string|null
    {
        if (!$codebase->classExists($command)) {
            return null;
        }

        $class = $codebase->classlike_storage_provider->get($command);

        // an abstract class may get the property from a child class
        if ($class->abstract) {
            return null;
        }

        /** @var array<string, Union|null> $ids the type of every property with the attribute */
        $ids = [];

        foreach ($class->declaring_property_ids as $propertyName => $declaringClass) {
            $property = $codebase->classlike_storage_provider->has($declaringClass)
                ? $codebase->classlike_storage_provider->get($declaringClass)->properties[$propertyName] ?? null
                : null;

            if ($property === null || self::attributes($property->attributes, Id::class) === []) {
                continue;
            }

            $ids[$propertyName] = $property->signature_type;
        }

        // older versions of Psalm keep the attributes of a promoted property on the parameter only
        foreach ($class->methods['__construct']->params ?? [] as $parameter) {
            if (!$parameter->promoted_property || self::attributes($parameter->attributes, Id::class) === []) {
                continue;
            }

            $ids[$parameter->name] ??= $parameter->signature_type;
        }

        foreach ($ids as $propertyName => $type) {
            if ($type !== null && !self::canBe($codebase, $type, AggregateRootId::class)) {
                return sprintf(
                    'Property %s::$%s is the #[Id] of a command handled by %s() and has to be an AggregateRootId.',
                    $class->name,
                    $propertyName,
                    $method,
                );
            }

            return null;
        }

        return sprintf(
            'Command %s handled by %s() needs a property with the #[Id] attribute, the aggregate is loaded by it.',
            $class->name,
            $method,
        );
    }

    /** @return list<string> */
    private static function checkQueryHandler(
        MethodStorage $method,
        ClassMethod $methodNode,
        AttributeStorage $answer,
    ): array {
        $name = $method->cased_name ?? '';
        $messages = [];
        $queries = self::classArgument($answer) ?? self::firstParameterClasses($method, $methodNode, false);

        if ($queries === null) {
            $messages[] = sprintf(
                'Query handler %s() needs a class as the type of its first parameter '
                . 'or the query class in the #[Answer] attribute.',
                $name,
            );
        }

        return [...$messages, ...self::checkServiceMethod('Query handler', 'query', $method)];
    }

    /**
     * A handler of a service is called from the library with one argument.
     *
     * @return list<string>
     *
     * @psalm-suppress InternalClass there is no public constant for the visibility of a method
     */
    private static function checkServiceMethod(string $kind, string $argument, MethodStorage $method): array
    {
        $name = $method->cased_name ?? '';
        $messages = [];

        if ($method->visibility !== ClassLikeAnalyzer::VISIBILITY_PUBLIC) {
            $messages[] = sprintf('%s %s() has to be public, the library calls it.', $kind, $name);
        }

        foreach (array_slice($method->params, 1) as $parameter) {
            if ($parameter->is_optional) {
                continue;
            }

            $messages[] = sprintf(
                '%s %s() is only called with the %s, parameter $%s cannot be filled.',
                $kind,
                $name,
                $argument,
                $parameter->name,
            );
        }

        return $messages;
    }

    /** @return list<string>|null null if the first parameter does not name the classes */
    private static function firstParameterClasses(
        MethodStorage $method,
        ClassMethod $methodNode,
        bool $allowUnion,
    ): array|null {
        $typeNode = ($methodNode->params[0] ?? null)?->type;
        $parameter = $method->params[0] ?? null;

        // the library cannot resolve self and static
        if (!$parameter instanceof FunctionLikeParameter) {
            return null;
        }

        if ($typeNode instanceof Name && $typeNode->isSpecialClassName()) {
            return null;
        }

        return self::classes($parameter->signature_type, $allowUnion);
    }

    /** @return list<string>|null null if the type is anything else than a class or a union of classes */
    private static function classes(Union|null $type, bool $allowUnion): array|null
    {
        $atomics = array_values($type?->getAtomicTypes() ?? []);

        if ($atomics === [] || (count($atomics) > 1 && !$allowUnion)) {
            return null;
        }

        $classes = [];

        foreach ($atomics as $atomic) {
            if (!$atomic instanceof TNamedObject || $atomic->extra_types !== []) {
                return null;
            }

            $classes[] = $atomic->value;
        }

        return $classes;
    }

    /** @return list<string>|null null if the attribute does not name a class */
    private static function classArgument(AttributeStorage $attribute): array|null
    {
        $type = $attribute->args[0]->type ?? null;

        if (!$type instanceof Union || $type->isNull()) {
            return null;
        }

        $classes = [];

        foreach ($type->getAtomicTypes() as $atomic) {
            if (!($atomic instanceof TLiteralClassString) && !($atomic instanceof TLiteralString)) {
                continue;
            }

            $classes[] = $atomic->value;
        }

        return $classes;
    }

    /** Whether a value of the type can be an instance of the class, false only if that is certain. */
    private static function canBe(Codebase $codebase, Union $type, string $class): bool
    {
        foreach ($type->getAtomicTypes() as $atomic) {
            if ($atomic instanceof TMixed || $atomic instanceof TObject) {
                return true;
            }

            if (!$atomic instanceof TNamedObject) {
                continue;
            }

            if (
                !$codebase->classExists($atomic->value)
                || $codebase->classExtendsOrImplements($atomic->value, $class)
                || !self::isFinal($codebase, $atomic->value)
            ) {
                return true;
            }
        }

        return false;
    }

    /** @psalm-suppress InternalMethod,InternalProperty there is no public way to get the storage of a class */
    private static function isFinal(Codebase $codebase, string $class): bool
    {
        return $codebase->classlike_storage_provider->get($class)->final;
    }

    /** The Symfony bundle also fills parameters with its Autowire attributes. */
    private static function isAutowired(Codebase $codebase, FunctionLikeParameter $parameter): bool
    {
        foreach ($parameter->attributes as $attribute) {
            $name = $attribute->fq_class_name;

            if ($name === self::AUTOWIRE) {
                return true;
            }

            if ($codebase->classExists($name) && $codebase->classExtends($name, self::AUTOWIRE)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<array-key, AttributeStorage> $attributes
     *
     * @return list<AttributeStorage>
     */
    private static function attributes(array $attributes, string $name): array
    {
        $found = [];

        foreach ($attributes as $attribute) {
            if ($attribute->fq_class_name !== $name) {
                continue;
            }

            $found[] = $attribute;
        }

        return $found;
    }
}
