<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Application;

use OrillaCart\Agents\Domain\AgentCheckoutRepository;
use OrillaCart\Integrations\Application\WebhookSender;
use OrillaCart\Jobs\Application\Dto\JobOutcome;
use OrillaCart\Jobs\Application\Dto\QueuedJob;
use OrillaCart\Jobs\Application\JobHandler;
use OrillaCart\Jobs\Application\JobProgress;
use OrillaCart\Jobs\Application\ShowsPayload;
use Psr\Clock\ClockInterface;

/**
 * POSTs an order, the session's items of it as they are now (AgentOrders), to the platform whose checkout session it came from (UCP's order
 * capability, PLAN 684): to the `config.webhook_url` its profile gives for that capability, with Webhook-Id (the
 * same on every try), Webhook-Timestamp and UCP-Agent naming the shop's profile, signed with the shop's key (RFC
 * 9421, over the method, the address, Content-Digest, Content-Type and UCP-Agent), so the platform knows the shop
 * sent it. Nothing goes unsigned, nor to a platform the owner does not serve. An answer other than 2xx is tried again later. A platform whose profile names no
 * address is told nothing: it asks (get_order).
 */
final readonly class TellAgentOfOrder implements JobHandler, ShowsPayload
{
    public const string TYPE = 'agents.order_update';
    /** An https address, written with the characters an address has: no name and password, no fragment. */
    private const string ADDRESS = '#^https://[A-Za-z0-9.-]{1,253}(:[0-9]{1,5})?(/[A-Za-z0-9._~%!$&\'()*+,;=:@/-]*)?(\?[A-Za-z0-9._~%!$&\'()*+,;=:@/?-]*)?$#D';

    public function __construct(
        private AgentCheckoutRepository $sessions,
        private ServedPlatforms $served,
        private PlatformProfiles $profiles,
        private AgentOrders $orders,
        private ShopSigningKeys $keys,
        private AgentEndpoints $endpoints,
        private WebhookSender $sender,
        private ClockInterface $clock,
    ) {}

    public static function type(): string
    {
        return self::TYPE;
    }

    public static function queue(): string
    {
        return 'webhooks';
    }

    public function maxAttempts(): int
    {
        return 6;
    }

    public function retryAfter(int $attempt): int
    {
        // 1, 4, 16 and 64 minutes, then about 4 hours: as the shop's own webhooks.
        return 60 * 4 ** ($attempt - 1);
    }

    public function lockSeconds(): int
    {
        // Reading the profile (five seconds) and one delivery (ten); the rest is slack.
        return 45;
    }

    public function handle(array $jobs, JobProgress $progress): array
    {
        foreach ($progress->oneByOne($jobs) as $job) {
            $progress->done($job, $this->deliver($job));
        }

        return [];
    }

    public function shownPayload(array $payload): array
    {
        return array_intersect_key($payload, ['order' => true, 'event' => true]);
    }

    public function shownKey(string $uniqueKey): ?string
    {
        // Its key names the agent's session.
        return null;
    }

    public function describe(array $payload, ?string $uniqueKey): string
    {
        return \sprintf('Tell the agent of order #%s how it stands', is_numeric($payload['order'] ?? null) ? (string) $payload['order'] : '?');
    }

    private function deliver(QueuedJob $job): JobOutcome
    {
        $session = \is_string($job->payload['session'] ?? null) ? $this->sessions->find($job->payload['session']) : null;
        $order = is_numeric($job->payload['order'] ?? null) ? (int) $job->payload['order'] : 0;
        $event = \is_string($job->payload['event'] ?? null) ? $job->payload['event'] : '';
        // The session forgotten, the shop no longer selling through agents, or not through this platform's: nobody to
        // tell.
        if ($session === null || $session->orderId() !== $order || $event === '' || !$this->served->serves($session->agent())) {
            return JobOutcome::done();
        }
        try {
            $url = self::address($this->profiles->fetch($session->agent()));
            if ($url === null) {
                return JobOutcome::done();
            }
            $body = (string) json_encode(
                ['ucp' => ['version' => Ucp::VERSION, 'status' => 'success', 'capabilities' => [Ucp::ORDER => [['version' => Ucp::VERSION]]]]] + $this->orders->forSession($session),
                JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
            );
        } catch (UcpError $e) {
            // The order is gone: nothing to tell. A profile that cannot be read now may be later.
            return $e->status === 404 ? JobOutcome::done() : JobOutcome::retry(self::server($session->agent()) . ': ' . $e->ucpCode);
        }
        $headers = [
            'Content-Type' => 'application/json',
            'UCP-Agent' => 'profile="' . $this->endpoints->profile() . '"',
            'Webhook-Id' => $event,
            'Webhook-Timestamp' => (string) $this->clock->now()->getTimestamp(),
        ];
        $signed = $this->keys->signed('POST', $url, $headers, $body);
        if ($signed === null) {
            return JobOutcome::retry('The shop has no signing key it can sign with: nothing goes to an agent unsigned.');
        }
        $response = $this->sender->post($url, $body, $headers + $signed);

        // The job keeps the server, not the address, whose path or query may hold the platform's key.
        return $response->succeeded() ? JobOutcome::done() : JobOutcome::retry(\sprintf('%s answered %s', self::server($url), $response->status ?? $response->error));
    }

    /**
     * Where the platform takes order updates: the address its profile gives for the order capability in the
     * version the shop speaks.
     *
     * @param array<string, mixed> $profile its `ucp` member
     */
    private static function address(array $profile): ?string
    {
        $capabilities = \is_array($profile['capabilities'] ?? null) ? $profile['capabilities'] : [];
        foreach (\is_array($capabilities[Ucp::ORDER] ?? null) ? $capabilities[Ucp::ORDER] : [] as $entry) {
            $url = \is_array($entry) && ($entry['version'] ?? null) === Ucp::VERSION && \is_array($entry['config'] ?? null) ? $entry['config']['webhook_url'] ?? null : null;
            if (\is_string($url) && \strlen($url) <= 500 && preg_match(self::ADDRESS, $url) === 1) {
                return $url;
            }
        }

        return null;
    }

    private static function server(string $url): string
    {
        $host = parse_url($url, \PHP_URL_HOST);

        return \is_string($host) && $host !== '' ? 'https://' . $host . '/…' : 'its address';
    }
}
