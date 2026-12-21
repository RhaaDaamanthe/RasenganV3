<?php

namespace App\Form;

use App\Entity\Rarities;
use App\Enum\CardType;
use Doctrine\ORM\EntityRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\File;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\NotNull;
use Symfony\Component\Validator\Constraints\Positive;

/**
 * Formulaire de l'éditeur de cartes (option `type` : animé, film ou jeu vidéo) : les champs
 * de la carte, l'image du perso et le cadrage (champs cachés remplis par `public/js/card_editor.js`).
 */
class CardEditeurType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $raretes = $options['raretes_disponibles'];
        /** @var CardType $type */
        $type = $options['type'];
        $libelle = $type->titleLabel();

        $builder
            ->add('nom', TextType::class, [
                'label' => 'Nom du perso',
                'constraints' => [new NotBlank(message: 'Le nom est obligatoire.')],
                'attr' => ['placeholder' => 'Ex : Sophie', 'maxlength' => 150, 'data-editeur' => 'nom'],
            ])
            ->add($type->titleProperty(), EntityType::class, [
                'class' => $type->titleClass(),
                'choice_label' => 'nom',
                // Les surnoms de l'œuvre sont aussi cherchés par select_recherche.js.
                'choice_attr' => fn ($titre) => $titre->getSurnoms() ? ['data-surnoms' => $titre->getSurnoms()] : [],
                'label' => $libelle,
                'placeholder' => 'Choisissez...',
                'constraints' => [new NotNull(message: sprintf('Champ « %s » obligatoire : son nom est écrit sur la carte.', $libelle))],
                'query_builder' => fn (EntityRepository $er) => $er->createQueryBuilder('t')->orderBy('t.nom', 'ASC'),
                // Remplacé par un champ de recherche (public/js/select_recherche.js).
                'attr' => ['data-editeur' => 'titre', 'data-recherche' => 'Rechercher par nom ou surnom...'],
            ])
            ->add('titreDeuxLignes', CheckboxType::class, [
                'label' => 'Titre sur 2 lignes (pour les noms longs)',
                'mapped' => false,
                'required' => false,
                'data' => (bool) ($options['data']?->getComposition()['titreDeuxLignes'] ?? false),
                'attr' => ['data-editeur' => 'titre-deux-lignes'],
            ])
            ->add('rarity', EntityType::class, [
                'class' => Rarities::class,
                'choice_label' => 'libelle',
                'label' => 'Rareté',
                'placeholder' => 'Choisissez une rareté',
                'constraints' => [new NotNull(message: 'La rareté est obligatoire.')],
                // Seules les raretés dont le cadre existe sont proposées.
                'query_builder' => fn (EntityRepository $er) => $er->createQueryBuilder('r')
                    ->where('r.id IN (:ids)')
                    ->setParameter('ids', $raretes ?: [0])
                    ->orderBy('r.id', 'ASC'),
                'attr' => ['data-editeur' => 'rarete'],
            ])
            ->add('evenement', TextType::class, [
                'label' => 'Événement (cartes Event)',
                'required' => false,
                'help' => 'Ex : Noël 2024. Même nom exact pour toutes les cartes du même événement.',
                // Suggestions : templates/_evenements_datalist.html.twig.
                'attr' => ['list' => 'evenements-existants', 'maxlength' => 100, 'autocomplete' => 'off', 'placeholder' => 'Aucun'],
            ])
            ->add('numero', IntegerType::class, [
                'label' => 'Numéro',
                'required' => false,
                'constraints' => [new Positive(message: 'Le numéro doit être positif.')],
                'attr' => ['min' => 1, 'data-editeur' => 'numero'],
            ])
            ->add('image', FileType::class, [
                'label' => 'Image du perso',
                'mapped' => false,
                'required' => $options['image_requise'],
                'help' => $options['image_requise']
                    ? 'JPG, PNG ou WEBP. Idéalement au moins 1350 px de large pour une carte nette.'
                    : 'Laisser vide pour garder l\'image actuelle.',
                'constraints' => array_filter([
                    $options['image_requise'] ? new NotNull(message: 'L\'image du perso est obligatoire.') : null,
                    new File(
                        maxSize: '20M',
                        mimeTypes: ['image/jpeg', 'image/png', 'image/webp'],
                        mimeTypesMessage: 'Veuillez envoyer une image JPG, PNG ou WEBP.',
                    ),
                ]),
                'attr' => ['accept' => 'image/jpeg,image/png,image/webp', 'data-editeur' => 'image'],
            ])
            ->add('description', TextareaType::class, [
                'label' => 'Description',
                'required' => false,
                'attr' => ['rows' => 3, 'placeholder' => 'Décrivez la carte...'],
            ])
            ->add('cadrageX', HiddenType::class, ['mapped' => false, 'attr' => ['data-editeur' => 'cadrage-x']])
            ->add('cadrageY', HiddenType::class, ['mapped' => false, 'attr' => ['data-editeur' => 'cadrage-y']])
            ->add('cadrageScale', HiddenType::class, ['mapped' => false, 'attr' => ['data-editeur' => 'cadrage-scale']])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        // data_class est déduite de la carte passée au formulaire.
        $resolver->setRequired('type');
        $resolver->setAllowedTypes('type', CardType::class);
        $resolver->setDefaults([
            'image_requise' => true,
            'raretes_disponibles' => [],
        ]);
        $resolver->setAllowedTypes('image_requise', 'bool');
        $resolver->setAllowedTypes('raretes_disponibles', 'int[]');
    }
}
