<?php

declare(strict_types=1);

namespace Patchlevel\EventSourcingPsalmPlugin;

use Patchlevel\EventSourcing\Aggregate\AggregateRoot;
use Patchlevel\EventSourcing\Aggregate\ChildAggregate;
use Patchlevel\EventSourcing\Attribute\Apply;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp;
use PhpParser\Node\Expr\AssignRef;
use PhpParser\Node\Expr\List_;
use PhpParser\Node\Expr\PostDec;
use PhpParser\Node\Expr\PostInc;
use PhpParser\Node\Expr\PreDec;
use PhpParser\Node\Expr\PreInc;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticPropertyFetch;
use Psalm\Codebase;
use Psalm\Context;
use Psalm\Storage\MethodStorage;

use function explode;
use function strtolower;

/** @internal */
final class Aggregates
{
    public static function isAggregateRoot(Codebase $codebase, string $class): bool
    {
        return $codebase->classImplements($class, AggregateRoot::class);
    }

    public static function isAggregate(Codebase $codebase, string $class): bool
    {
        return self::isAggregateRoot($codebase, $class)
            || $codebase->classImplements($class, ChildAggregate::class);
    }

    public static function isApplyMethod(MethodStorage $method): bool
    {
        foreach ($method->attributes as $attribute) {
            if ($attribute->fq_class_name === Apply::class) {
                return true;
            }
        }

        return false;
    }

    /** Returns the method the analysed code is in, also when the code is inside of a closure. */
    public static function currentMethod(Codebase $codebase, Context $context): MethodStorage|null
    {
        if ($context->calling_method_id === null) {
            return null;
        }

        return self::method($codebase, $context->calling_method_id);
    }

    /** @psalm-suppress InternalMethod there is no public way to get the storage of a method */
    public static function method(Codebase $codebase, string $methodId): MethodStorage|null
    {
        $declaringMethodId = $codebase->getDeclaringMethodId($methodId);

        if ($declaringMethodId === null) {
            return null;
        }

        [$class, $name] = explode('::', $declaringMethodId);

        if (!$codebase->classlike_storage_provider->has($class)) {
            return null;
        }

        return $codebase->classlike_storage_provider->get($class)->methods[strtolower($name)] ?? null;
    }

    /** @return list<PropertyFetch|StaticPropertyFetch> */
    public static function writtenProperties(Expr $expr): array
    {
        if (
            $expr instanceof Assign
            || $expr instanceof AssignOp
            || $expr instanceof AssignRef
            || $expr instanceof PreInc
            || $expr instanceof PreDec
            || $expr instanceof PostInc
            || $expr instanceof PostDec
        ) {
            return self::targetProperties($expr->var);
        }

        return [];
    }

    /** @return list<PropertyFetch|StaticPropertyFetch> */
    public static function targetProperties(Expr $expr): array
    {
        while ($expr instanceof ArrayDimFetch) {
            $expr = $expr->var;
        }

        if ($expr instanceof PropertyFetch || $expr instanceof StaticPropertyFetch) {
            return [$expr];
        }

        $properties = [];

        if ($expr instanceof List_) {
            foreach ($expr->items as $item) {
                if ($item === null) {
                    continue;
                }

                $properties = [...$properties, ...self::targetProperties($item->value)];
            }
        }

        return $properties;
    }
}
