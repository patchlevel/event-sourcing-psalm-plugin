<?php

declare(strict_types=1);

namespace Patchlevel\EventSourcingPsalmPlugin;

use Override;
use Patchlevel\EventSourcingPsalmPlugin\Issue\UnusedAggregateProperty;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\NodeFinder;
use Psalm\CodeLocation;
use Psalm\IssueBuffer;
use Psalm\Plugin\EventHandler\AfterClassLikeAnalysisInterface;
use Psalm\Plugin\EventHandler\Event\AfterClassLikeAnalysisEvent;

use function array_key_exists;
use function sprintf;

final class UnusedProperty implements AfterClassLikeAnalysisInterface
{
    #[Override]
    public static function afterStatementAnalysis(AfterClassLikeAnalysisEvent $event): bool|null
    {
        $storage = $event->getClasslikeStorage();

        if ($storage->abstract || !Aggregates::isAggregate($event->getCodebase(), $storage->name)) {
            return null;
        }

        $writtenInApply = [];

        foreach ($event->getStmt()->getMethods() as $method) {
            $methodStorage = $storage->methods[$method->name->toLowerString()] ?? null;

            if ($methodStorage === null || !Aggregates::isApplyMethod($methodStorage)) {
                continue;
            }

            $writtenInApply += self::writtenPropertyNames($method);
        }

        foreach ($event->getStmt()->getProperties() as $property) {
            if ($property->isStatic()) {
                continue;
            }

            foreach ($property->props as $item) {
                $name = $item->name->toString();

                if ($item->default !== null || array_key_exists($name, $writtenInApply)) {
                    continue;
                }

                IssueBuffer::maybeAdd(
                    new UnusedAggregateProperty(
                        sprintf(
                            'Property "%s" of aggregate "%s" is never written in an #[Apply] method '
                            . 'and is therefore unused.',
                            $name,
                            $storage->name,
                        ),
                        new CodeLocation($event->getStatementsSource(), $item),
                    ),
                    [
                        ...$storage->suppressed_issues,
                        ...$storage->properties[$name]->suppressed_issues ??
                    [],
                    ],
                );
            }
        }

        return null;
    }

    /** @return array<string, true> */
    private static function writtenPropertyNames(ClassMethod $method): array
    {
        $names = [];

        $expressions = (new NodeFinder())->find(
            $method->stmts ?? [],
            static fn (Node $node): bool => $node instanceof Expr,
        );

        foreach ($expressions as $expression) {
            if (!$expression instanceof Expr) {
                continue;
            }

            foreach (Aggregates::writtenProperties($expression) as $property) {
                if (
                    !$property instanceof PropertyFetch
                    || !$property->var instanceof Variable
                    || $property->var->name !== 'this'
                    || !$property->name instanceof Identifier
                ) {
                    continue;
                }

                $names[$property->name->toString()] = true;
            }
        }

        return $names;
    }
}
