<?php

declare(strict_types=1);

namespace Patchlevel\EventSourcingPsalmPlugin;

use Override;
use Patchlevel\EventSourcing\Attribute\ChildAggregate;
use Patchlevel\EventSourcing\Attribute\Id;
use Psalm\Plugin\EventHandler\AfterClassLikeVisitInterface;
use Psalm\Plugin\EventHandler\Event\AfterClassLikeVisitEvent;

use function in_array;

final class MarkEntryPoints implements AfterClassLikeVisitInterface
{
    #[Override]
    public static function afterClassLikeVisit(AfterClassLikeVisitEvent $event): void
    {
        $storage = $event->getStorage();

        foreach ($storage->methods as $method) {
            if (!Aggregates::isApplyMethod($method)) {
                continue;
            }

            $method->public_api = true;
        }

        foreach ($storage->properties as $property) {
            foreach ($property->attributes as $attribute) {
                if (!in_array($attribute->fq_class_name, [Id::class, ChildAggregate::class], true)) {
                    continue;
                }

                // Psalm merges these with the issues of the class by key, so the keys must not be used there
                $property->suppressed_issues[-1] = 'UnusedProperty';
                $property->suppressed_issues[-2] = 'PossiblyUnusedProperty';
            }
        }
    }
}
