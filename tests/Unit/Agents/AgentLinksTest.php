<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Agents;

use OrillaCart\Agents\Application\AgentLinks;
use OrillaCart\Agents\Application\Dto\LinkRequest;
use OrillaCart\Tests\Fixtures\Agents\AgentLinking;
use OrillaCart\Tests\Fixtures\Agents\AgentShop;
use OrillaCart\Tests\Fixtures\Agents\NetworkAccounts;
use PHPUnit\Framework\TestCase;

/**
 * PLAN 1331: ending an account's links ends all that was given for it until then, on every site of a network: a
 * code not used yet, an access token, a refresh token.
 */
final class AgentLinksTest extends TestCase
{
    private const string CLIENT = 'https://agent.example/client.json';
    private const string BACK = 'https://agent.example/back';
    private const string VERIFIER = 'a-verifier-of-forty-three-characters-at-least-1';
    private const int CUSTOMER = 41;

    private AgentShop $agents;
    private NetworkAccounts $accounts;
    private AgentLinks $here;
    private AgentLinks $sister;

    protected function setUp(): void
    {
        $this->agents = new AgentShop();
        $this->accounts = new NetworkAccounts([self::CUSTOMER => 0]);
        $this->here = new AgentLinking($this->agents, $this->accounts)->service();
        $this->sister = new AgentLinking($this->agents, $this->accounts)->service();
    }

    public function testACodeGivenBeforeTheLinksEndedGivesNoTokens(): void
    {
        $here = $this->code($this->here);
        $sister = $this->code($this->sister);

        $this->here->endOf(self::CUSTOMER);
        $this->agents->shop->clock->sleep(5);

        self::assertSame([400, 'invalid_grant'], $this->exchanged($this->here, $here));
        self::assertSame([400, 'invalid_grant'], $this->exchanged($this->sister, $sister), 'nor on another site of the network');
        self::assertSame([200, null], $this->exchanged($this->here, $this->code($this->here)), 'the customer links again');
    }

    public function testTheTokensOfEverySiteEndWithTheLinks(): void
    {
        [, $tokens] = $this->token($this->sister, $this->code($this->sister));
        $access = self::text($tokens['access_token'] ?? null);
        self::assertSame(self::CUSTOMER, $this->sister->authenticate($access)?->customerId);
        self::assertCount(1, $this->sister->ofCustomer(self::CUSTOMER));

        $this->agents->shop->clock->sleep(5);
        $this->here->endOf(self::CUSTOMER);
        $this->agents->shop->clock->sleep(5);

        self::assertNull($this->sister->authenticate($access));
        self::assertSame([], $this->sister->ofCustomer(self::CUSTOMER));
        [$status, $answer] = $this->sister->tokenAnswer(['grant_type' => 'refresh_token', 'client_id' => self::CLIENT, 'refresh_token' => $tokens['refresh_token'] ?? null]);
        self::assertSame([400, 'invalid_grant'], [$status, $answer['error'] ?? null]);
    }

    public function testARefreshedLinkHolds(): void
    {
        [, $tokens] = $this->token($this->here, $this->code($this->here));
        $this->agents->shop->clock->sleep(5);

        [$status, $answer] = $this->here->tokenAnswer(['grant_type' => 'refresh_token', 'client_id' => self::CLIENT, 'refresh_token' => $tokens['refresh_token'] ?? null]);

        self::assertSame(200, $status);
        self::assertSame(self::CUSTOMER, $this->here->authenticate(self::text($answer['access_token'] ?? null))?->customerId);
    }

    public function testNothingHoldsForAnAccountThatIsGone(): void
    {
        $code = $this->code($this->here);
        [, $tokens] = $this->token($this->sister, $this->code($this->sister));

        unset($this->accounts->ended[self::CUSTOMER]);
        $this->here->endOf(self::CUSTOMER);

        self::assertSame([400, 'invalid_grant'], $this->exchanged($this->here, $code));
        self::assertNull($this->sister->authenticate(self::text($tokens['access_token'] ?? null)));
    }

    private function code(AgentLinks $links): string
    {
        $challenge = rtrim(strtr(base64_encode(hash('sha256', self::VERIFIER, true)), '+/', '-_'), '=');
        $address = $links->approve(new LinkRequest(self::CLIENT, AgentLinking::PLATFORM, 'Agent', self::BACK, $challenge, null, AgentLinks::SCOPES), self::CUSTOMER);
        parse_str((string) parse_url($address, \PHP_URL_QUERY), $query);

        return self::text($query['code'] ?? null);
    }

    /** @return array{int, array<string, mixed>} */
    private function token(AgentLinks $links, string $code): array
    {
        return $links->tokenAnswer(['grant_type' => 'authorization_code', 'client_id' => self::CLIENT, 'redirect_uri' => self::BACK, 'code' => $code, 'code_verifier' => self::VERIFIER]);
    }

    /** @return array{int, mixed} the status and the error, null for none */
    private function exchanged(AgentLinks $links, string $code): array
    {
        [$status, $answer] = $this->token($links, $code);

        return [$status, $answer['error'] ?? null];
    }

    private static function text(mixed $value): string
    {
        self::assertIsString($value);

        return $value;
    }
}
