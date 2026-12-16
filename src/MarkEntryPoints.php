<?php

declare(strict_types=1);

namespace Patchlevel\EventSourcingPsalmPlugin;

use Override;
use Patchlevel\EventSourcing\Attribute\Apply;
use Psalm\Plugin\EventHandler\AfterClassLikeVisitInterface;
use Psalm\Plugin\EventHandler\Event\AfterClassLikeVisitEvent;

final class MarkEntryPoints implements AfterClassLikeVisitInterface
{
    #[Override]
    public static function afterClassLikeVisit(AfterClassLikeVisitEvent $event): void
    {
        foreach ($event->getStorage()->methods as $method) {
            foreach ($method->attributes as $attribute) {
                if ($attribute->fq_class_name !== Apply::class) {
                    continue;
                }

                $method->public_api = true;
            }
        }
    }
}
