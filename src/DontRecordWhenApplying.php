<?php

declare(strict_types=1);

namespace Patchlevel\EventSourcingPsalmPlugin;

use Override;
use Patchlevel\EventSourcingPsalmPlugin\Issue\RecordThatInApply;
use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\NodeFinder;
use Psalm\Codebase;
use Psalm\CodeLocation;
use Psalm\IssueBuffer;
use Psalm\Plugin\EventHandler\AfterMethodCallAnalysisInterface;
use Psalm\Plugin\EventHandler\Event\AfterMethodCallAnalysisEvent;

use function array_key_exists;
use function explode;
use function in_array;
use function sprintf;
use function strtolower;

final class DontRecordWhenApplying implements AfterMethodCallAnalysisInterface
{
    /** @var array<string, bool> */
    private static array $recordsEventCache = [];

    #[Override]
    public static function afterMethodCallAnalysis(AfterMethodCallAnalysisEvent $event): void
    {
        $codebase = $event->getCodebase();
        [$class, $methodName] = explode('::', $event->getMethodId());

        if (!Aggregates::isAggregate($codebase, $class)) {
            return;
        }

        $method = Aggregates::currentMethod($codebase, $event->getContext());

        if ($method === null || !Aggregates::isApplyMethod($method)) {
            return;
        }

        $visited = [];

        if (!self::recordsEvent($codebase, $class, $methodName, $visited)) {
            return;
        }

        $source = $event->getStatementsSource();

        IssueBuffer::maybeAdd(
            new RecordThatInApply(
                sprintf(
                    'Method %s::%s() records an event and is called from apply method %s().',
                    $class,
                    Aggregates::method($codebase, $event->getMethodId())->cased_name ?? $methodName,
                    $method->cased_name ?? '',
                ),
                new CodeLocation($source, $event->getExpr()),
            ),
            $source->getSuppressedIssues(),
        );
    }

    /** @param array<string, true> $visited */
    private static function recordsEvent(Codebase $codebase, string $class, string $methodName, array &$visited): bool
    {
        $methodName = strtolower($methodName);

        if ($methodName === 'recordthat') {
            return true;
        }

        $key = sprintf('%s::%s', $class, $methodName);

        if (array_key_exists($key, self::$recordsEventCache)) {
            return self::$recordsEventCache[$key];
        }

        if (array_key_exists($key, $visited)) {
            return false;
        }

        $visited[$key] = true;
        $result = false;

        foreach (self::calledMethodNames($codebase, $key) as $calledMethodName) {
            if (self::recordsEvent($codebase, $class, $calledMethodName, $visited)) {
                $result = true;
                break;
            }
        }

        return self::$recordsEventCache[$key] = $result;
    }

    /**
     * Collects the names of all methods the given method calls on its own instance
     * ($this->, self::, static::, parent::). Calls on other objects are ignored.
     *
     * @return list<string>
     */
    private static function calledMethodNames(Codebase $codebase, string $methodId): array
    {
        $location = Aggregates::method($codebase, $methodId)?->stmt_location;

        if ($location === null) {
            return [];
        }

        $nodeFinder = new NodeFinder();
        $methodNode = $nodeFinder->findFirst(
            $codebase->getStatementsForFile($location->file_path),
            static fn (Node $node): bool => $node instanceof ClassMethod
                && $node->getStartFilePos() === $location->raw_file_start,
        );

        if (!$methodNode instanceof ClassMethod) {
            return [];
        }

        $names = [];

        foreach ($nodeFinder->findInstanceOf($methodNode->stmts ?? [], MethodCall::class) as $call) {
            if (
                !$call->var instanceof Variable
                || $call->var->name !== 'this'
                || !$call->name instanceof Identifier
            ) {
                continue;
            }

            $names[] = $call->name->toString();
        }

        foreach ($nodeFinder->findInstanceOf($methodNode->stmts ?? [], StaticCall::class) as $call) {
            if (
                !$call->class instanceof Name
                || !in_array($call->class->toLowerString(), ['self', 'static', 'parent'], true)
                || !$call->name instanceof Identifier
            ) {
                continue;
            }

            $names[] = $call->name->toString();
        }

        return $names;
    }
}
