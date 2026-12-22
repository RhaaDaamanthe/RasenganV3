<?php

namespace App\EventListener;

use App\Entity\Badge;
use App\Entity\MouvementBadge;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Events;
use Doctrine\ORM\PersistentCollection;

/**
 * Journalise chaque badge ajouté à / retiré d'un joueur (App\Entity\MouvementBadge), au
 * moment du flush : couvre BadgeService (paliers) comme l'attribution manuelle de l'admin.
 */
#[AsDoctrineListener(event: Events::onFlush)]
final class JournalBadgesListener
{
    public function onFlush(OnFlushEventArgs $args): void
    {
        $em = $args->getObjectManager();
        $uow = $em->getUnitOfWork();
        $metadata = $em->getClassMetadata(MouvementBadge::class);

        foreach ($uow->getScheduledCollectionUpdates() as $collection) {
            if (!$collection instanceof PersistentCollection
                || !$collection->getOwner() instanceof User
                || $collection->getMapping()->fieldName !== 'badges') {
                continue;
            }

            $user = $collection->getOwner();
            $mouvements = [
                ...array_map(fn (Badge $b) => new MouvementBadge($user, $b, true), $collection->getInsertDiff()),
                ...array_map(fn (Badge $b) => new MouvementBadge($user, $b, false), $collection->getDeleteDiff()),
            ];

            foreach ($mouvements as $mouvement) {
                $em->persist($mouvement);
                $uow->computeChangeSet($metadata, $mouvement);
            }
        }
    }
}
