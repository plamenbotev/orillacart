<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Agents;

use OrillaCart\Agents\Application\AgentCommerceSwitch;
use OrillaCart\Agents\Application\AgentOrderUpdates;
use OrillaCart\Agents\Application\Dto\AgentCaller;
use OrillaCart\Agents\Application\ServedPlatforms;
use OrillaCart\Agents\Application\ShopSigningKeys;
use OrillaCart\Agents\Application\SigningKeyStore;
use OrillaCart\Agents\Application\TellAgentOfOrder;
use OrillaCart\Integrations\Application\Dto\WebhookResponse;
use OrillaCart\Integrations\Application\WebhookSender;
use OrillaCart\Jobs\Application\Dto\QueuedJob;
use OrillaCart\Tests\Fixtures\Agents\AgentShop;
use OrillaCart\Tests\Fixtures\Jobs\RecordedProgress;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/** PLAN 1331: the platforms the shop answers are the ones it tells of their orders. */
final class ServedPlatformsTest extends TestCase
{
    private AgentShop $agents;
    /** @var list<string> the bodies sent to platforms */
    private array $sent = [];

    protected function setUp(): void
    {
        $this->agents = new AgentShop();
    }

    public function testTheOwnersChoiceSaysWhichPlatformsAreServed(): void
    {
        $served = new ServedPlatforms($this->agents->switch());
        $serves = fn(): array => [$served->serves('https://Agent.example/profile'), $served->serves('https://other.example/agent.example')];

        self::assertSame([true, true], $serves());
        $this->agents->platforms = ['agent.example'];
        $this->agents->which = AgentCommerceSwitch::ONLY;
        self::assertSame([true, false], $serves());
        $this->agents->which = AgentCommerceSwitch::EXCEPT;
        self::assertSame([false, true], $serves());
        $this->agents->on = false;
        self::assertSame([false, false], $serves());
    }

    public function testAPlatformNoLongerServedIsNotToldOfItsOrders(): void
    {
        $id = $this->agents->checkouts->create(['line_items' => [['item' => ['id' => 'prod_10'], 'quantity' => 2]]], new AgentCaller('https://agent.example/profile'))['id'] ?? null;
        self::assertIsString($id);
        $order = $this->agents->order([10 => 2, 11 => 1]);
        $this->agents->checkouts->ordered($this->agents->session($id)->shopCartId(), $order);
        $job = new QueuedJob('1', 'webhooks', TellAgentOfOrder::TYPE, null, ['order' => $order, 'session' => $id, 'event' => 'event-1'], 1, 1);

        $handler = $this->handler();
        $handler->handle([$job], new RecordedProgress()->progress);
        self::assertCount(1, $this->sent);
        self::assertStringContainsString('prod_10', $this->sent[0]);
        self::assertStringNotContainsString('prod_11', $this->sent[0], 'of its session\'s items only');

        $this->agents->platforms = ['agent.example'];
        $this->agents->which = AgentCommerceSwitch::EXCEPT;
        $handler->handle([$job], new RecordedProgress()->progress);
        self::assertCount(1, $this->sent, 'an update queued before is not sent');

        $jobs = $this->agents->shop->jobs->with($handler);
        $updates = new AgentOrderUpdates($this->agents->sessions, new ServedPlatforms($this->agents->switch()), $this->agents->shop->orders, $jobs->jobs);
        $updates->changed($order);
        $jobs->runAll();
        self::assertCount(1, $this->sent, 'nor is a new one queued');
        $this->agents->which = AgentCommerceSwitch::ANY;
        $updates->changed($order);
        $jobs->runAll();
        self::assertCount(2, $this->sent);
    }

    private function handler(): TellAgentOfOrder
    {
        $sender = new class (function (string $body): void {
            $this->sent[] = $body;
        }) implements WebhookSender {
            /** @param \Closure(string): void $sent */
            public function __construct(private readonly \Closure $sent) {}

            public function post(string $url, string $body, array $headers): WebhookResponse
            {
                ($this->sent)($body);

                return new WebhookResponse(200, '', 1);
            }
        };
        $store = new class implements SigningKeyStore {
            /** @var list<array{kid: string, jwk: array<string, string>, private: string, created: int, retired: ?int}> */
            private array $keys = [];

            public function all(): array
            {
                return $this->keys;
            }

            public function begin(array $keys): bool
            {
                $this->keys = $keys;

                return true;
            }

            public function replace(array $keys): void
            {
                $this->keys = $keys;
            }
        };
        $keys = new ShopSigningKeys($store, $this->agents->shop->clock, new NullLogger());
        $keys->published();

        return new TellAgentOfOrder($this->agents->sessions, new ServedPlatforms($this->agents->switch()), $this->agents->profiles(), $this->agents->orders, $keys, $this->agents->endpoints, $sender, $this->agents->shop->clock);
    }
}
