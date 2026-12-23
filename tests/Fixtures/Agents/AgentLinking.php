<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Agents;

use OrillaCart\Agents\Application\AgentLinks;
use OrillaCart\Agents\Application\AgentLinkSettings;
use OrillaCart\Agents\Application\LinkCodes;
use OrillaCart\Agents\Application\LinkedAccounts;
use OrillaCart\Agents\Application\LinkEndpoints;
use OrillaCart\Agents\Domain\AgentLink;
use OrillaCart\Agents\Domain\AgentLinkRepository;
use OrillaCart\Integrations\Application\OAuthServer;
use OrillaCart\Shared\Domain\IssuedTokens;
use OrillaCart\Tests\Fixtures\Shared\FixedShopManagers;

/**
 * Buyers' account links of a shop that lets agent.example link them, over one site's links and codes, with the
 * accounts of the network it is of.
 */
final class AgentLinking
{
    public const string PLATFORM = 'agent.example';

    /** @var array<string, AgentLink> the site's links, by customer and client */
    public array $links = [];
    /** @var array<string, array{client: string, redirect: string, challenge: string, customer: int, scopes: list<string>, issued: int}> */
    public array $codes = [];

    /** @param NetworkAccounts $accounts the accounts, which the sites of a network share */
    public function __construct(private readonly AgentShop $agents, private readonly NetworkAccounts $accounts) {}

    public function service(): AgentLinks
    {
        return new AgentLinks(
            $this->agents->switch(),
            $this->settings(),
            $this->endpoints(),
            $this->agents->endpoints,
            $this->records(),
            $this->givenCodes(),
            // Reads the platforms' own documents, when a buyer is asked: not a part of what holds after.
            new \ReflectionClass(OAuthServer::class)->newInstanceWithoutConstructor(),
            new FixedShopManagers(),
            $this->agents->shop->clock,
            $this->agents->shop->transactions,
            $this->moments(),
        );
    }

    public function endpoints(): LinkEndpoints
    {
        return new class implements LinkEndpoints {
            public function issuer(): string
            {
                return 'https://shop.example/ucp/oauth';
            }

            public function authorization(): string
            {
                return 'https://shop.example/?link=1';
            }

            public function token(): string
            {
                return 'https://shop.example/ucp/oauth/token';
            }

            public function revocation(): string
            {
                return 'https://shop.example/ucp/oauth/revoke';
            }

            public function resourceMetadata(): string
            {
                return 'https://shop.example/.well-known/oauth-protected-resource';
            }
        };
    }

    private function settings(): AgentLinkSettings
    {
        return new class implements AgentLinkSettings {
            public function on(): bool
            {
                return true;
            }

            public function set(bool $on): void {}

            public function platforms(): array
            {
                return [AgentLinking::PLATFORM];
            }

            public function setPlatforms(array $hosts): void {}
        };
    }

    private function moments(): LinkedAccounts
    {
        return new class ($this->accounts) implements LinkedAccounts {
            public function __construct(private readonly NetworkAccounts $accounts) {}

            public function endAt(int $customerId, \DateTimeImmutable $moment): void
            {
                if (isset($this->accounts->ended[$customerId])) {
                    $this->accounts->ended[$customerId] = max($this->accounts->ended[$customerId], $moment->getTimestamp());
                }
            }

            public function holds(int $customerId, \DateTimeImmutable $givenAt): bool
            {
                return isset($this->accounts->ended[$customerId]) && $givenAt->getTimestamp() > $this->accounts->ended[$customerId];
            }
        };
    }

    private function givenCodes(): LinkCodes
    {
        return new class ($this) implements LinkCodes {
            public function __construct(private readonly AgentLinking $site) {}

            public function issue(array $grant, int $seconds): string
            {
                $code = 'ulc_' . bin2hex(random_bytes(24));
                $this->site->codes[$code] = $grant;

                return $code;
            }

            public function redeem(#[\SensitiveParameter] string $code): ?array
            {
                $grant = $this->site->codes[$code] ?? null;
                unset($this->site->codes[$code]);

                return $grant;
            }

            public function spent(#[\SensitiveParameter] string $code): ?array
            {
                return null;
            }
        };
    }

    private function records(): AgentLinkRepository
    {
        return new class ($this) implements AgentLinkRepository {
            public function __construct(private readonly AgentLinking $site) {}

            public function find(int $id): ?AgentLink
            {
                return null;
            }

            public function forPair(int $customerId, string $clientId): ?AgentLink
            {
                return $this->site->links[$customerId . ' ' . $clientId] ?? null;
            }

            public function withAccessHash(string $hash): ?AgentLink
            {
                return array_find($this->site->links, static fn(AgentLink $link): bool => $link->grants($hash));
            }

            public function forRefresh(string $hash): ?AgentLink
            {
                return array_find($this->site->links, static fn(AgentLink $link): bool => $link->refreshes($hash));
            }

            public function grant(int $customerId, string $clientId, string $platform, array $scopes, IssuedTokens $tokens, \DateTimeImmutable $now): void
            {
                $link = new AgentLink($customerId, $clientId, $platform, implode(' ', $scopes), $tokens, $now);
                new \ReflectionProperty(AgentLink::class, 'id')->setValue($link, \count($this->site->links) + 1);
                $this->site->links[$customerId . ' ' . $clientId] = $link;
            }

            public function ofCustomer(int $customerId): array
            {
                return array_values(array_filter($this->site->links, static fn(AgentLink $link): bool => $link->customerId() === $customerId));
            }

            public function save(AgentLink $link): void {}

            public function remove(AgentLink $link): void
            {
                unset($this->site->links[$link->customerId() . ' ' . $link->clientId()]);
            }

            public function removeOfCustomer(int $customerId): int
            {
                $before = \count($this->site->links);
                $this->site->links = array_filter($this->site->links, static fn(AgentLink $link): bool => $link->customerId() !== $customerId);

                return $before - \count($this->site->links);
            }

            public function removeOutside(array $platforms): int
            {
                return 0;
            }

            public function removeExpired(\DateTimeImmutable $before): int
            {
                return 0;
            }
        };
    }
}
