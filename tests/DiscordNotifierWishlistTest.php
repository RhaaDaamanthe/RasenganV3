<?php

namespace App\Tests;

use App\Entity\User;
use App\Service\DiscordNotifier;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Drop d'une carte que des joueurs ont en wishlist : ils sont nommés dans l'embed ; seul le
 * receveur est mentionné en haut du message, et le regroupement des drops est inchangé.
 */
class DiscordNotifierWishlistTest extends TestCase
{
    /** @var list<array{method: string, url: string, body: array<string, mixed>}> */
    private array $requetes = [];
    private DiscordNotifier $notifier;

    protected function setUp(): void
    {
        $client = new MockHttpClient(function (string $method, string $url, array $options) {
            $this->requetes[] = ['method' => $method, 'url' => $url, 'body' => json_decode($options['body'], true) ?? []];

            return new MockResponse('{"id": "42", "attachments": []}', ['http_code' => 200]);
        });

        $this->notifier = new DiscordNotifier(
            $client,
            new NullLogger(),
            $this->createMock(UrlGeneratorInterface::class),
            new ArrayAdapter(),
            new RequestStack(),
            sys_get_temp_dir(),
            'https://discord.test/api/webhooks/1/token',
        );
    }

    public function testLesJoueursQuiVeulentLaCarteSontNommesDansLEmbed(): void
    {
        $alice = (new User())->setPseudo('Alice')->setDiscordId('111');
        $bob = (new User())->setPseudo('Bob')->setDiscordId('222');
        $carla = (new User())->setPseudo('Carla'); // sans discordId : pseudo en gras

        $this->notifier->notifyDrop($alice, 'Naruto', 'Naruto', 'Rares', 'Anime', null, [$bob, $carla]);

        $body = $this->requetes[0]['body'];
        self::assertSame('<@111>', $body['content'], 'Seul le receveur est mentionné en haut du message.');

        $champ = end($body['embeds'][0]['fields']);
        self::assertSame('💖 Dans la wishlist de', $champ['name']);
        self::assertSame('<@222>, **Carla**', $champ['value']);
    }

    public function testLeRegroupementDesDropsEstInchange(): void
    {
        $alice = (new User())->setPseudo('Alice')->setDiscordId('111');
        $bob = (new User())->setPseudo('Bob')->setDiscordId('222');

        $this->notifier->notifyDrop($alice, 'Naruto', 'Naruto', 'Communes', 'Anime', null);
        $this->notifier->notifyDrop($alice, 'Sasuke', 'Naruto', 'Communes', 'Anime', null, [$bob]);

        self::assertSame(['POST', 'PATCH'], array_column($this->requetes, 'method'));
    }
}
