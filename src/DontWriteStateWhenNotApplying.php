<?php

declare(strict_types=1);

namespace Patchlevel\EventSourcingPsalmPlugin;

use Override;
use Patchlevel\EventSourcingPsalmPlugin\Issue\StateWriteOutsideApply;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticPropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\Unset_;
use Psalm\Codebase;
use Psalm\CodeLocation;
use Psalm\Context;
use Psalm\IssueBuffer;
use Psalm\Plugin\EventHandler\AfterExpressionAnalysisInterface;
use Psalm\Plugin\EventHandler\AfterStatementAnalysisInterface;
use Psalm\Plugin\EventHandler\Event\AfterExpressionAnalysisEvent;
use Psalm\Plugin\EventHandler\Event\AfterStatementAnalysisEvent;
use Psalm\StatementsSource;
use Psalm\Type\Atomic\TNamedObject;

use function in_array;
use function is_string;
use function sprintf;

final class DontWriteStateWhenNotApplying implements AfterExpressionAnalysisInterface, AfterStatementAnalysisInterface
{
    #[Override]
    public static function afterExpressionAnalysis(AfterExpressionAnalysisEvent $event): bool|null
    {
        self::check(
            Aggregates::writtenProperties($event->getExpr()),
            $event->getContext(),
            $event->getStatementsSource(),
            $event->getCodebase(),
        );

        return null;
    }

    #[Override]
    public static function afterStatementAnalysis(AfterStatementAnalysisEvent $event): bool|null
    {
        $stmt = $event->getStmt();

        if (!$stmt instanceof Unset_) {
            return null;
        }

        foreach ($stmt->vars as $var) {
            self::check(
                Aggregates::targetProperties($var),
                $event->getContext(),
                $event->getStatementsSource(),
                $event->getCodebase(),
            );
        }

        return null;
    }

    /** @param list<PropertyFetch|StaticPropertyFetch> $properties */
    private static function check(
        array $properties,
        Context $context,
        StatementsSource $source,
        Codebase $codebase,
    ): void {
        if ($properties === []) {
            return;
        }

        $class = $source->getFQCLN();

        if ($class === null || !Aggregates::isAggregateRoot($codebase, $class)) {
            return;
        }

        $method = Aggregates::currentMethod($codebase, $context);

        if ($method === null || Aggregates::isApplyMethod($method)) {
            return;
        }

        foreach ($properties as $property) {
            if (!self::isAggregateState($property, $class, $context, $source, $codebase)) {
                continue;
            }

            IssueBuffer::maybeAdd(
                new StateWriteOutsideApply(
                    sprintf(
                        'Aggregate state property "%s" should only be written in an #[Apply] method, '
                        . 'but is written in "%s::%s()".',
                        $property->name instanceof Identifier ? $property->name->toString() : '{expression}',
                        $class,
                        $method->cased_name ?? '',
                    ),
                    new CodeLocation($source, $property),
                ),
                $source->getSuppressedIssues(),
            );
        }
    }

    private static function isAggregateState(
        PropertyFetch|StaticPropertyFetch $property,
        string $class,
        Context $context,
        StatementsSource $source,
        Codebase $codebase,
    ): bool {
        if ($property instanceof StaticPropertyFetch) {
            if (!$property->class instanceof Name) {
                return false;
            }

            if (in_array($property->class->toLowerString(), ['self', 'static', 'parent'], true)) {
                return true;
            }

            /** @var mixed $resolvedName */
            $resolvedName = $property->class->getAttribute('resolvedName');

            return is_string($resolvedName) && Aggregates::isAggregateRoot($codebase, $resolvedName);
        }

        if ($property->var instanceof Variable && $property->var->name === 'this') {
            return Aggregates::isAggregateRoot($codebase, $class);
        }

        $type = $source->getNodeTypeProvider()->getType($property->var);

        if ($type === null && $property->var instanceof Variable && is_string($property->var->name)) {
            $type = $context->vars_in_scope['$' . $property->var->name] ?? null;
        }

        if ($type === null) {
            return false;
        }

        foreach ($type->getAtomicTypes() as $atomicType) {
            if (!$atomicType instanceof TNamedObject || !Aggregates::isAggregateRoot($codebase, $atomicType->value)) {
                return false;
            }
        }

        return true;
    }
}
