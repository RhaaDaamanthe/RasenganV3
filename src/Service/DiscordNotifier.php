<?php

namespace App\Service;

use App\Entity\TradeOffer;
use App\Entity\TradeOfferItem;
use App\Enum\CardType;
use App\Entity\User;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Mime\Part\DataPart;
use Symfony\Component\Mime\Part\Multipart\FormDataPart;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class DiscordNotifier
{
    /** Discord plafonne un message à 10 embeds et 10 pièces jointes. */
    private const MAX_EMBEDS = 10;

    /**
     * Filet de sécurité : au-delà, on repart sur un message neuf même si le
     * destinataire n'a pas changé. Éditer un message vieux de plusieurs heures
     * le laisserait enfoui dans l'historique du salon, invisible.
     */
    private const BATCH_TTL = 1800;

    /** Un seul message de drop est "ouvert" à la fois : c'est toujours le dernier publié. */
    private const BATCH_KEY = 'discord_drop_current_batch';

    /**
     * Envois Discord en attente, exécutés après la réponse HTTP (voir defer()).
     *
     * @var list<\Closure(): void>
     */
    private array $pending = [];

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly LoggerInterface $logger,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly CacheItemPoolInterface $cache,
        private readonly RequestStack $requestStack,
        private readonly string $publicDir,
        private readonly ?string $webhookUrl,
        private readonly ?string $tradeWebhookUrl = null,
    ) {
    }

    /**
     * @param list<User> $wishlisteurs joueurs qui avaient la carte en wishlist (receveur compris) : mentionnés
     */
    public function notifyDrop(
        User $user,
        string $cardName,
        string $category,
        string $rarity,
        string $type,
        ?string $imagePath,
        array $wishlisteurs = [],
    ): void {
        if (!$this->webhookUrl) {
            return;
        }

        $absoluteImagePath = $this->resolveImagePath($imagePath);
        if ($imagePath && !$absoluteImagePath) {
            $this->logger->warning('Image de carte introuvable, notification Discord envoyée sans visuel', [
                'imagePath' => $imagePath,
                'publicDir' => $this->publicDir,
            ]);
        }

        $embed = [
            'title' => $cardName,
            'description' => \sprintf('🎁 **%s** a obtenu une nouvelle carte !', $user->getPseudo()),
            'color' => $this->colorForRarity($rarity),
            'fields' => [
                ['name' => 'Catégorie', 'value' => $category, 'inline' => true],
                ['name' => 'Rareté', 'value' => $rarity, 'inline' => true],
                ['name' => 'Type', 'value' => $type, 'inline' => true],
            ],
        ];

        // Joueurs qui avaient la carte en wishlist : nommés dans l'embed (mention cliquable
        // s'ils ont un discordId) et notifiés via le "content" du message.
        if ($wishlisteurs !== []) {
            $embed['fields'][] = [
                'name' => '💖 Dans la wishlist de',
                'value' => implode(', ', array_map(
                    fn (User $u) => $u->getDiscordId() ? \sprintf('<@%s>', $u->getDiscordId()) : '**' . $u->getPseudo() . '**',
                    $wishlisteurs,
                )),
                'inline' => false,
            ];
        }

        // Les drops s'accumulent dans un même message tant qu'il s'agit du même
        // joueur et du même type. Dès qu'on attribue à quelqu'un d'autre (ou qu'on
        // passe des animes aux films), le message précédent est clos et un nouveau
        // s'ouvre : on n'édite ainsi jamais autre chose que le dernier message du salon.
        $owner = $this->ownerKey($user, $type);

        $this->defer(function () use ($owner, $user, $embed, $absoluteImagePath, $wishlisteurs): void {
            try {
                $batch = $this->loadBatch($owner);

                // Une mention ne notifie qu'à la création d'un message (pas sur une édition) :
                // une carte voulue par d'autres ouvre donc toujours un nouveau message.
                if ($batch !== null && $wishlisteurs === [] && \count($batch['embeds']) < self::MAX_EMBEDS) {
                    $this->appendToBatch($owner, $user, $batch, $embed, $absoluteImagePath);
                } else {
                    $this->startBatch($owner, $user, $embed, $absoluteImagePath, $wishlisteurs);
                }
            } catch (\Throwable $e) {
                // Un souci Discord (rate limit, réseau, webhook invalide) ne doit jamais faire échouer l'attribution de carte.
                $this->logger->warning('Échec de la notification Discord', ['exception' => $e]);
            }
        });
    }

    /**
     * Exécute les envois mis en attente pendant la requête. Appelé une fois la réponse
     * envoyée au navigateur (kernel.terminate), ou en fin de commande console.
     */
    #[AsEventListener(event: KernelEvents::TERMINATE)]
    #[AsEventListener(event: ConsoleEvents::TERMINATE)]
    public function flushPending(): void
    {
        // Les envois se font dans l'ordre d'appel : le regroupement des drops en dépend.
        while ($task = array_shift($this->pending)) {
            $task();
        }
    }

    /**
     * Un webhook lent ne doit pas ralentir la page (la roue attend la réponse avant
     * d'afficher la carte) : pendant une requête HTTP, l'appel à Discord est reporté
     * après l'envoi de la réponse. Hors requête (console), il part immédiatement.
     *
     * Le contenu du message est construit avant l'appel : seul l'envoi est différé.
     *
     * @param \Closure(): void $task
     */
    private function defer(\Closure $task): void
    {
        if ($this->requestStack->getMainRequest() === null) {
            $task();

            return;
        }

        $this->pending[] = $task;
    }

    /**
     * Prévient le destinataire qu'une offre d'échange l'attend.
     */
    public function notifyTradeProposed(TradeOffer $offer): void
    {
        $proposer = $offer->getProposer();
        $recipient = $offer->getRecipient();

        $isCounter = $offer->getParentOffer() !== null;
        $verb = $isCounter ? 'a envoyé une contre-offre à' : 'propose un échange à';

        $this->send($this->tradeWebhookUrl, [
            'title' => $isCounter ? "🔁 Contre-offre d'échange" : '🔁 Nouvelle offre d\'échange',
            'description' => \sprintf('**%s** %s **%s**.', $proposer->getPseudo(), $verb, $recipient->getPseudo()),
            'color' => 0xE76D0A,
            'url' => $this->tradeUrl($offer),
            'fields' => [
                [
                    'name' => \sprintf('%s donne', $proposer->getPseudo()),
                    'value' => $this->describeSide($offer, $proposer),
                    'inline' => true,
                ],
                [
                    'name' => \sprintf('%s donne', $recipient->getPseudo()),
                    'value' => $this->describeSide($offer, $recipient),
                    'inline' => true,
                ],
                [
                    'name' => 'Expire',
                    // Horodatage Discord : affiché dans le fuseau de chacun, en relatif ("dans 7 jours").
                    'value' => \sprintf('<t:%d:R>', $offer->getExpiresAt()->getTimestamp()),
                    'inline' => false,
                ],
            ],
        ], $recipient, $offer);
    }

    /**
     * Prévient que l'échange a été conclu et les cartes transférées.
     */
    public function notifyTradeAccepted(TradeOffer $offer): void
    {
        $proposer = $offer->getProposer();
        $recipient = $offer->getRecipient();

        $this->send($this->tradeWebhookUrl, [
            'title' => '✅ Échange conclu',
            'description' => \sprintf(
                '**%s** a accepté l\'offre de **%s**. Les cartes ont été transférées !',
                $recipient->getPseudo(),
                $proposer->getPseudo()
            ),
            'color' => 0x4CAF50,
            'url' => $this->tradeUrl($offer),
            'fields' => [
                [
                    'name' => \sprintf('%s reçoit', $recipient->getPseudo()),
                    'value' => $this->describeSide($offer, $proposer),
                    'inline' => true,
                ],
                [
                    'name' => \sprintf('%s reçoit', $proposer->getPseudo()),
                    'value' => $this->describeSide($offer, $recipient),
                    'inline' => true,
                ],
            ],
        ], $proposer, $offer);
    }

    /**
     * Liste les cartes mises sur la table par un joueur, au format lisible dans un embed.
     */
    private function describeSide(TradeOffer $offer, User $user): string
    {
        $lines = [];

        foreach ($offer->getItemsOfferedBy($user) as $item) {
            $card = $item->getCard();
            if ($card !== null) {
                $lines[] = \sprintf('• %s x%d', $card->getNom(), $item->getQuantity());
            }
        }

        // Un champ d'embed Discord ne peut pas être vide et est plafonné à 1024 caractères.
        if (!$lines) {
            return '—';
        }

        $value = implode("\n", $lines);

        return mb_strlen($value) > 1024 ? mb_substr($value, 0, 1021) . '...' : $value;
    }

    private function tradeUrl(TradeOffer $offer): ?string
    {
        try {
            return $this->urlGenerator->generate(
                'app_trade_show',
                ['id' => $offer->getId()],
                UrlGeneratorInterface::ABSOLUTE_URL
            );
        } catch (\Throwable) {
            // Hors contexte HTTP (commande console) sans default_uri configuré.
            return null;
        }
    }

    /**
     * Envoie une notification d'échange (non regroupée) : un embed récapitulatif,
     * suivi d'un embed par carte engagée, avec son visuel comme pour les drops.
     *
     * @param array<string, mixed> $embed
     * @param User|null            $mention joueur à notifier, s'il a renseigné son identifiant Discord
     */
    private function send(?string $webhookUrl, array $embed, ?User $mention, TradeOffer $offer): void
    {
        if (!$webhookUrl) {
            return;
        }

        if (($embed['url'] ?? null) === null) {
            unset($embed['url']);
        }

        $embeds = [$embed];
        $files = [];

        foreach ($offer->getItems() as $item) {
            // Discord plafonne à 10 embeds : au-delà, les cartes restent listées dans le récapitulatif.
            if (\count($embeds) >= self::MAX_EMBEDS) {
                break;
            }

            if ($item->getCard() === null) {
                continue;
            }

            $cardEmbed = $this->tradeCardEmbed($offer, $item);

            $absoluteImagePath = $this->resolveImagePath($item->getCard()->getImagePath());
            if ($absoluteImagePath !== null) {
                $filename = $this->attachmentName(\count($embeds), $absoluteImagePath);
                $cardEmbed['image'] = ['url' => 'attachment://' . $filename];
                $files[$filename] = $absoluteImagePath;
            }

            $embeds[] = $cardEmbed;
        }

        $payload = ['embeds' => $embeds] + $this->mentionPayload($mention);

        $this->defer(function () use ($webhookUrl, $payload, $files): void {
            try {
                $this->request('POST', $webhookUrl, $payload, $files);
            } catch (\Throwable $e) {
                // Un souci Discord (rate limit, réseau, webhook invalide) ne doit jamais faire échouer l'action métier.
                $this->logger->warning('Échec de la notification Discord', ['exception' => $e]);
            }
        });
    }

    /**
     * Embed d'une carte engagée dans un échange, sur le modèle de celui d'un drop.
     *
     * @return array<string, mixed>
     */
    private function tradeCardEmbed(TradeOffer $offer, TradeOfferItem $item): array
    {
        $card = $item->getCard();
        $type = CardType::fromCard($card);
        $rarity = $card->getRarity()?->getLibelle() ?? '';
        $receiver = $item->getOwner() === $offer->getProposer() ? $offer->getRecipient() : $offer->getProposer();

        return [
            'title' => $item->getQuantity() > 1 ? \sprintf('%s x%d', $card->getNom(), $item->getQuantity()) : $card->getNom(),
            'description' => \sprintf('**%s** ➜ **%s**', $item->getOwner()->getPseudo(), $receiver->getPseudo()),
            'color' => $this->colorForRarity($rarity),
            'fields' => [
                ['name' => 'Catégorie', 'value' => $type->titleOf($card)?->getNom() ?: '—', 'inline' => true],
                ['name' => 'Rareté', 'value' => $rarity ?: '—', 'inline' => true],
                ['name' => 'Type', 'value' => $type->discordLabel(), 'inline' => true],
            ],
        ];
    }

    /**
     * Première carte de la fenêtre : on crée un message et on retient son id pour pouvoir l'enrichir ensuite.
     *
     * @param array<string, mixed> $embed
     */
    /**
     * @param list<User> $wishlisteurs mentionnés en plus du joueur
     */
    private function startBatch(string $owner, User $user, array $embed, ?string $absoluteImagePath, array $wishlisteurs = []): void
    {
        $filename = $absoluteImagePath ? $this->attachmentName(0, $absoluteImagePath) : null;
        if ($filename !== null) {
            $embed['image'] = ['url' => 'attachment://' . $filename];
        }

        $payload = ['embeds' => [$embed]] + $this->mentionPayload([$user, ...$wishlisteurs]);

        // wait=true force Discord à renvoyer le message créé, dont on a besoin pour l'éditer ensuite.
        $message = $this->request('POST', $this->webhookUrl . '?wait=true', $payload, $filename !== null ? [$filename => $absoluteImagePath] : []);
        if ($message === null) {
            return;
        }

        $this->saveBatch($owner, [
            'messageId' => (string) $message['id'],
            'embeds' => [$embed],
            'attachmentIds' => $this->attachmentIds($message),
        ]);
    }

    /**
     * Cartes suivantes : on édite le message existant au lieu d'en publier un nouveau.
     *
     * @param array{messageId: string, embeds: list<array<string, mixed>>, attachmentIds: list<string>} $batch
     * @param array<string, mixed>                                                                      $embed
     */
    private function appendToBatch(string $owner, User $user, array $batch, array $embed, ?string $absoluteImagePath): void
    {
        $index = \count($batch['embeds']);
        $filename = $absoluteImagePath ? $this->attachmentName($index, $absoluteImagePath) : null;
        if ($filename !== null) {
            $embed['image'] = ['url' => 'attachment://' . $filename];
        }

        $embeds = [...$batch['embeds'], $embed];

        // Sur un PATCH, "attachments" fait autorité : toute pièce jointe non listée
        // est retirée du message, il faut donc rappeler celles déjà présentes.
        $attachments = [];
        foreach ($batch['attachmentIds'] as $existingId) {
            $attachments[] = ['id' => $existingId];
        }
        if ($filename !== null) {
            // Pour une nouvelle pièce jointe, l'id est l'index du fichier envoyé dans cette requête.
            $attachments[] = ['id' => 0, 'filename' => $filename];
        }

        $payload = ['embeds' => $embeds, 'attachments' => $attachments];

        // On ne renvoie pas "content" : sur un PATCH, un champ omis reste inchangé,
        // la mention du premier message est donc conservée sans re-notifier.
        $message = $this->request(
            'PATCH',
            $this->webhookUrl . '/messages/' . $batch['messageId'],
            $payload,
            $filename !== null ? [$filename => $absoluteImagePath] : []
        );

        if ($message === null) {
            // Message supprimé ou introuvable : on repart sur un message neuf
            // plutôt que de perdre la notification.
            $this->cache->deleteItem(self::BATCH_KEY);
            $this->startBatch($owner, $user, $embed, $absoluteImagePath);

            return;
        }

        $this->saveBatch($owner, [
            'messageId' => $batch['messageId'],
            'embeds' => $embeds,
            'attachmentIds' => $this->attachmentIds($message),
        ]);
    }

    /**
     * Une mention ne notifie que si elle est dans le "content" : placée dans un
     * embed, Discord l'affiche en surbrillance mais ne prévient personne.
     *
     * @return array<string, mixed>
     */
    private function mentionPayload(User|array|null $users): array
    {
        $ids = [];
        foreach (\is_array($users) ? $users : [$users] as $user) {
            if ($user?->getDiscordId()) {
                $ids[] = $user->getDiscordId();
            }
        }
        $ids = array_values(array_unique($ids));

        if ($ids === []) {
            return [];
        }

        return [
            'content' => implode(' ', array_map(fn (string $id) => \sprintf('<@%s>', $id), $ids)),
            'allowed_mentions' => ['parse' => [], 'users' => $ids],
        ];
    }

    /**
     * Exécute la requête, en multipart si des images doivent être jointes.
     *
     * @param array<string, mixed>  $payload
     * @param array<string, string> $files   nom de la pièce jointe => chemin absolu
     *
     * @return array<string, mixed>|null le message renvoyé par Discord, ou null si l'appel a échoué
     */
    private function request(string $method, string $url, array $payload, array $files = []): ?array
    {
        if ($files) {
            $parts = ['payload_json' => json_encode($payload, JSON_THROW_ON_ERROR)];
            foreach (array_keys($files) as $index => $filename) {
                $parts[\sprintf('files[%d]', $index)] = DataPart::fromPath($files[$filename], $filename);
            }
            $formData = new FormDataPart($parts);

            $response = $this->httpClient->request($method, $url, [
                'headers' => $formData->getPreparedHeaders()->toArray(),
                'body' => $formData->bodyToString(),
            ]);
        } else {
            $response = $this->httpClient->request($method, $url, ['json' => $payload]);
        }

        // Les réponses du client HTTP sont "lazy" : la requête ne part vraiment
        // que lorsqu'on consulte la réponse (ex: getStatusCode()).
        $status = $response->getStatusCode();
        if ($status >= 300) {
            $this->logger->warning(\sprintf('Discord a refusé la notification (HTTP %d): %s', $status, $response->getContent(false)));

            return null;
        }

        // Un webhook sans "wait=true" répond 204 sans corps : rien à décoder.
        return 204 === $status ? null : $response->toArray(false);
    }

    /**
     * Préfixe le nom de fichier par son rang : deux exemplaires de la même carte
     * dans un message donneraient sinon deux pièces jointes homonymes, et
     * "attachment://" ne saurait plus laquelle désigner.
     */
    private function attachmentName(int $index, string $absoluteImagePath): string
    {
        return $index . '_' . basename($absoluteImagePath);
    }

    /**
     * @param array<string, mixed> $message
     *
     * @return list<string>
     */
    private function attachmentIds(array $message): array
    {
        $ids = array_map(
            static fn (array $attachment): string => (string) $attachment['id'],
            $message['attachments'] ?? []
        );

        // Discord ne liste pas dans "attachments" les fichiers utilisés par un embed.
        // Leur identifiant reste toutefois présent dans l'URL CDN de l'image.
        foreach ($message['embeds'] ?? [] as $embed) {
            $url = $embed['image']['url'] ?? null;
            if (\is_string($url) && preg_match('~/attachments/\d+/(\d+)/~', $url, $matches)) {
                $ids[] = $matches[1];
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * Identifie le destinataire du message en cours : joueur + type de carte.
     * Deux drops partagent un message si et seulement si cette clé est identique.
     */
    private function ownerKey(User $user, string $type): string
    {
        return $user->getId() . ':' . $type;
    }

    /**
     * Renvoie le message en cours s'il appartient bien à ce destinataire.
     * Si le précédent drop concernait quelqu'un d'autre, on repart de zéro.
     *
     * @return array{owner: string, messageId: string, embeds: list<array<string, mixed>>, attachmentIds: list<string>}|null
     */
    private function loadBatch(string $owner): ?array
    {
        $item = $this->cache->getItem(self::BATCH_KEY);
        if (!$item->isHit()) {
            return null;
        }

        $batch = $item->get();

        return ($batch['owner'] ?? null) === $owner ? $batch : null;
    }

    /**
     * @param array{messageId: string, embeds: list<array<string, mixed>>, attachmentIds: list<string>} $batch
     */
    private function saveBatch(string $owner, array $batch): void
    {
        $item = $this->cache->getItem(self::BATCH_KEY);
        $item->set(['owner' => $owner] + $batch);
        $item->expiresAfter(self::BATCH_TTL);
        $this->cache->save($item);
    }

    private function colorForRarity(string $rarity): int
    {
        return match (mb_strtolower($rarity)) {
            'communes' => 0x95A5A6,
            'rares' => 0x3498DB,
            'épiques', 'epiques' => 0x9B59B6,
            'légendaires', 'legendaires' => 0xF1C40F,
            'mythiques' => 0xE74C3C,
            default => 0x2ECC71,
        };
    }

    private function resolveImagePath(?string $path): ?string
    {
        if (!$path || str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return null;
        }

        $absolute = rtrim($this->publicDir, '/\\') . '/' . ltrim($path, '/');

        return is_file($absolute) ? $absolute : null;
    }
}
