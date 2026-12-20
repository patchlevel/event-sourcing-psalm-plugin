<?php

declare(strict_types=1);

namespace Patchlevel\EventSourcingPsalmPlugin;

use Override;
use Patchlevel\EventSourcingPsalmPlugin\Issue\InvalidApply;
use Psalm\IssueBuffer;
use Psalm\Plugin\EventHandler\AfterClassLikeAnalysisInterface;
use Psalm\Plugin\EventHandler\Event\AfterClassLikeAnalysisEvent;

final class InvalidApplyMethod implements AfterClassLikeAnalysisInterface
{
    #[Override]
    public static function afterStatementAnalysis(AfterClassLikeAnalysisEvent $event): bool|null
    {
        $storage = $event->getClasslikeStorage();
        $codebase = $event->getCodebase();

        if (!ApplyMethods::supports($codebase, $storage->name)) {
            return null;
        }

        foreach (ApplyMethods::of($codebase, $storage->name)->errors as [$message, $method, $declaringClass]) {
            // a method of another class is reported at the aggregate, the mistake may only exist there
            $location = $declaringClass->name === $storage->name ? $method->location : $storage->location;

            if ($location === null) {
                continue;
            }

            IssueBuffer::maybeAdd(
                new InvalidApply($message, $location),
                [...$storage->suppressed_issues, ...$method->suppressed_issues],
            );
        }

        return null;
    }
}
