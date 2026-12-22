<?php

namespace App\Enum;

/**
 * Origine d'une carte obtenue (journal des obtentions, App\Entity\Obtention).
 * Pour le récap annuel : roue, manuel et mythique comptent comme des drops, pas l'échange.
 */
enum SourceObtention: string
{
    case Roue = 'roue';
    case Manuel = 'manuel';
    case Mythique = 'mythique';
    case Echange = 'echange';

    public function estUnDrop(): bool
    {
        return $this !== self::Echange;
    }
}
