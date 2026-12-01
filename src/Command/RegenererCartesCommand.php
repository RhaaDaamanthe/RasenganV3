<?php

namespace App\Command;

use App\Enum\CardType;
use App\Service\CardComposer;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Régénère l'image de toutes les cartes (animé, film, jeu vidéo) créées avec l'éditeur, par
 * exemple après avoir remplacé un cadre (public/images/cadres/<famille>/) ou modifié la mise
 * en page dans CardComposer.
 */
#[AsCommand(name: 'app:cartes:regenerer', description: 'Régénère les images des cartes créées avec l\'éditeur')]
final class RegenererCartesCommand extends Command
{
    public function __construct(
        private readonly CardComposer $composer,
        private readonly EntityManagerInterface $em,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $cartes = array_merge(...array_map(
            fn (CardType $type) => $this->em->getRepository($type->cardClass())->findComposees(),
            CardType::cases(),
        ));
        if ($cartes === []) {
            $io->success('Aucune carte créée avec l\'éditeur.');

            return Command::SUCCESS;
        }

        $echecs = 0;
        $io->progressStart(count($cartes));
        foreach ($cartes as $carte) {
            try {
                $this->composer->generer($carte);
            } catch (\Throwable $e) {
                ++$echecs;
                $io->newLine();
                $io->error(sprintf('#%d %s : %s', $carte->getId(), $carte->getNom(), $e->getMessage()));
            }
            $io->progressAdvance();
        }
        $io->progressFinish();
        $this->em->flush();

        if ($echecs > 0) {
            $io->warning(sprintf('%d carte(s) régénérée(s), %d échec(s).', count($cartes) - $echecs, $echecs));

            return Command::FAILURE;
        }
        $io->success(sprintf('%d carte(s) régénérée(s).', count($cartes)));

        return Command::SUCCESS;
    }
}
