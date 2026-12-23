<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Agents;

use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\ServerRequest;
use OrillaCart\Agents\Application\AgentCatalog;
use OrillaCart\Agents\Application\AgentErrors;
use OrillaCart\Agents\Application\AgentSignatures;
use OrillaCart\Agents\Application\Dto\CatalogSearch;
use OrillaCart\Agents\Application\IdempotentAnswers;
use OrillaCart\Agents\Application\ServedPlatforms;
use OrillaCart\Agents\Application\ShopSigningKeys;
use OrillaCart\Agents\Application\SigningKeyStore;
use OrillaCart\Agents\Application\UcpService;
use OrillaCart\Agents\Http\UcpRestAction;
use OrillaCart\Platform\Serialization\SerializerFactory;
use OrillaCart\Shared\Http\Output\JsonResponder;
use OrillaCart\Shared\Http\Routing\Route;
use OrillaCart\Shared\Http\Routing\RouteDefinition;
use OrillaCart\Shared\I18n\AskedLanguage;
use OrillaCart\Shared\I18n\Language;
use OrillaCart\Tests\Fixtures\Agents\AgentLinking;
use OrillaCart\Tests\Fixtures\Agents\AgentShop;
use OrillaCart\Tests\Fixtures\Agents\InMemoryUsedSignatures;
use OrillaCart\Tests\Fixtures\Agents\NetworkAccounts;
use OrillaCart\Tests\Fixtures\Agents\SigningAgent;
use OrillaCart\Tests\Fixtures\Shared\CountingRateLimiter;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/** PLAN 1331: what an agent's request over REST leaves behind, and what its signature opens. */
final class UcpRestActionTest extends TestCase
{
    private const string PROFILE = 'https://agent.example/profile';
    private const string LINES = '{"line_items":[{"item":{"id":"prod_10"},"quantity":2}],"buyer":{"email":"ada@shop.test"}}';

    private AgentShop $agents;
    private SigningAgent $platform;
    private InMemoryUsedSignatures $used;
    private CountingRateLimiter $limits;
    /** @var array<string, array{body: string, answer: array{status: int, body: array<string, mixed>}|null}> by idempotency key */
    private array $answered = [];
    private UcpRestAction $action;

    protected function setUp(): void
    {
        $this->agents = new AgentShop();
        $this->platform = new SigningAgent();
        $this->platform->at = $this->agents->shop->clock->now()->getTimestamp();
        $this->agents->keys = [$this->platform->jwk()];
        $this->used = new InMemoryUsedSignatures($this->agents->shop->clock);
        $this->limits = new CountingRateLimiter();
        $psr17 = new Psr17Factory();
        $this->action = new UcpRestAction($this->ucp(), new JsonResponder(new SerializerFactory()->create(), $psr17, $psr17), $this->limits);
    }

    public function testEveryRequestIsCountedAndReadsUnderALimitOfTheirOwn(): void
    {
        [, $made] = $this->ask('POST', '/ucp/checkout-sessions', self::LINES);
        $this->ask('GET', '/ucp/checkout-sessions/{id}', '', self::id($made));
        $this->ask('GET', '/ucp/checkout-sessions/{id}', '', 'chk_' . str_repeat('0', 32));

        self::assertSame(['ucp|ip:203.0.113.9' => 1, 'ucp_reads|ip:203.0.113.9' => 2], $this->limits->hits);
    }

    public function testAReadPastItsLimitKeepsNoSignature(): void
    {
        [, $made] = $this->ask('POST', '/ucp/checkout-sessions', self::LINES);
        $this->limits->limits['ucp_reads'] = 0;

        self::assertSame(429, $this->ask('GET', '/ucp/checkout-sessions/{id}', '', self::id($made), true)[0]);
        self::assertSame([], $this->used->kept);
    }

    public function testNothingIsKeptForARequestAboutASessionThatIsNotThere(): void
    {
        $checkout = 'chk_' . str_repeat('0', 32);
        $cart = 'cart_' . str_repeat('0', 32);

        self::assertSame(404, $this->ask('GET', '/ucp/checkout-sessions/{id}', '', $checkout, true)[0]);
        self::assertSame(404, $this->ask('PUT', '/ucp/checkout-sessions/{id}', self::LINES, $checkout, true)[0]);
        self::assertSame(404, $this->ask('POST', '/ucp/checkout-sessions/{id}/cancel', '', $checkout, true)[0]);
        foreach ([['GET', '/ucp/carts/{id}', '', $cart], ['PUT', '/ucp/carts/{id}', self::LINES, $cart], ['POST', '/ucp/carts/{id}/cancel', '', $cart], ['POST', '/ucp/checkout-sessions', '{"cart_id":"' . $cart . '"}', null]] as [$method, $path, $body, $id]) {
            [$status, $answer] = $this->ask($method, $path, $body, $id, true);
            self::assertSame(200, $status);
            self::assertStringContainsString('"code":"not_found"', (string) json_encode($answer), $method . ' ' . $path);
        }

        self::assertSame([], $this->used->kept, 'no signature');
        self::assertSame([], $this->answered, 'no idempotency key');
    }

    public function testASessionASignedRequestMadeIsNotAnsweredToAnUnsignedOne(): void
    {
        [$status, $made] = $this->ask('POST', '/ucp/checkout-sessions', self::LINES, null, true);
        self::assertSame(201, $status);
        $id = self::id($made);

        self::assertSame(200, $this->ask('GET', '/ucp/checkout-sessions/{id}', '', $id, true)[0]);
        self::assertSame(404, $this->ask('GET', '/ucp/checkout-sessions/{id}', '', $id)[0]);
        // The same idempotency key and body, unsigned: not the answer the signed request was given.
        [, $other] = $this->ask('POST', '/ucp/checkout-sessions', self::LINES);
        self::assertNotSame($id, self::id($other));
    }

    /** A signature that covers only what Web Bot Auth asks says who sent the request, and is no proof of the whole of it. */
    public function testASignatureOfPartOfTheRequestOpensNothingASignedOneMade(): void
    {
        $id = self::id($this->ask('POST', '/ucp/checkout-sessions', self::LINES, null, true)[1]);
        $now = $this->agents->shop->clock->now()->getTimestamp();
        $partly = $this->platform->webBotAuth('GET', 'shop.example', '/ucp/checkout-sessions/' . $id, [], '', $now - 5, $now + 300);

        self::assertSame(404, $this->ask('GET', '/ucp/checkout-sessions/{id}', '', $id, headers: $partly)[0]);
    }

    /**
     * @param array<string, string> $headers
     *
     * @return array{int, array<mixed>} the status and the answer
     */
    private function ask(string $method, string $path, string $body, ?string $id = null, bool $signed = false, array $headers = []): array
    {
        $target = str_replace('{id}', (string) $id, $path);
        $headers += ['UCP-Agent' => 'profile="' . self::PROFILE . '"'] + ($method === 'GET' ? [] : ['Idempotency-Key' => 'key-1']) + ($body === '' ? [] : ['Content-Type' => 'application/json']);
        if ($signed) {
            $headers += $this->platform->sign($method, 'shop.example', $target, $headers, $body);
        }
        $request = new ServerRequest($method, 'https://shop.example' . $target, $headers, $body, '1.1', ['REMOTE_ADDR' => '203.0.113.9'])
            ->withAttribute(RouteDefinition::ATTRIBUTE, new RouteDefinition(UcpRestAction::class, $path, [$method], Route::PUBLIC, 'wp_rest'));
        $response = $this->action->handle($id === null ? $request : $request->withAttribute('id', $id));
        $answer = json_decode((string) $response->getBody(), true);
        self::assertIsArray($answer);

        return [$response->getStatusCode(), $answer];
    }

    /** @param array<mixed> $answer */
    private static function id(array $answer): string
    {
        self::assertIsString($answer['id'] ?? null);

        return $answer['id'];
    }

    private function ucp(): UcpService
    {
        $switch = $this->agents->switch();
        $clock = $this->agents->shop->clock;
        $linking = new AgentLinking($this->agents, new NetworkAccounts([]));

        return new UcpService(
            $switch,
            $this->agents->profiles(),
            $this->answers(),
            new class implements AgentCatalog {
                public function search(CatalogSearch $search, ?int $customer = null): array
                {
                    return ['products' => [], 'pagination' => ['has_next_page' => false, 'total_count' => 0]];
                }

                public function lookup(array $ids, ?int $customer = null): array
                {
                    return ['products' => []];
                }
            },
            $this->agents->checkouts,
            $this->agents->endpoints,
            new AgentSignatures($this->agents->profiles(), $switch, $clock, $this->used),
            new ShopSigningKeys(new class implements SigningKeyStore {
                public function all(): array
                {
                    return [];
                }

                public function begin(array $keys): bool
                {
                    return true;
                }

                public function replace(array $keys): void {}
            }, $clock, new NullLogger()),
            $this->agents->shop->currencies,
            $this->agents->orders,
            new class implements AgentErrors {
                public function met(string $platform, string $operation, string $code, string $text, \DateTimeImmutable $at): void {}

                public function last(): array
                {
                    return [];
                }
            },
            $clock,
            $linking->service(),
            $linking->endpoints(),
            new class implements AskedLanguage {
                public function in(string $tags, \Closure $work): mixed
                {
                    return $work();
                }

                public function best(string $tags): ?Language
                {
                    return null;
                }
            },
            new ServedPlatforms($switch),
        );
    }

    private function answers(): IdempotentAnswers
    {
        return new class ($this->answered) implements IdempotentAnswers {
            /** @param array<string, array{body: string, answer: array{status: int, body: array<string, mixed>}|null}> $answered */
            public function __construct(private array &$answered) {}

            public function claim(string $key, string $body): ?array
            {
                $known = $this->answered[$key] ?? null;
                $this->answered[$key] ??= ['body' => $body, 'answer' => null];

                return $known;
            }

            public function keep(string $key, string $body, array $answer): void
            {
                $this->answered[$key] = ['body' => $body, 'answer' => $answer];
            }

            public function release(string $key): void
            {
                unset($this->answered[$key]);
            }
        };
    }
}
