<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Application;

use OrillaCart\Agents\Application\Dto\LinkedBuyer;
use OrillaCart\Agents\Application\Dto\LinkRequest;
use OrillaCart\Agents\Domain\AgentLink;
use OrillaCart\Agents\Domain\AgentLinkRepository;
use OrillaCart\Integrations\Application\OAuthServer;
use OrillaCart\Integrations\Domain\OAuthError;
use OrillaCart\Shared\Domain\IssuedTokens;
use OrillaCart\Shared\Persistence\Transactions;
use OrillaCart\Shared\Users\ShopManagers;
use OrillaCart\Storefront\Application\LinkedAssistants;
use Psr\Clock\ClockInterface;

/**
 * Buyers link their account to a platform whose agents shop for them (design 76; UCP's identity linking). An
 * OAuth server of its own, apart from the one the manager's assistants log in through:
 * - only when the owner switched linking on, and only for a client whose address is at a host the owner named;
 *   a client is its metadata document, read as the manager's server reads them; none registers itself;
 * - the buyer, logged in at the shop and no member of its staff, says yes on a storefront page;
 * - authorization code with PKCE (S256), public clients, redirect addresses matched exactly;
 * - a code is good once for ten minutes, an access token for an hour, a refresh token for thirty days and once.
 *   The refresh token it replaced, shown again, ends the link; so does revoking either token (RFC 7009);
 * - a link ends with the account it is of and when its password changes: every code and token given until then
 *   (LinkedAccounts), on every site of a network;
 * - the tokens open the shop's UCP endpoints as that customer, nothing else, and nothing a manager's token opens.
 */
final readonly class AgentLinks implements LinkedAssistants
{
    public const string CAPABILITY = 'dev.ucp.common.identity_linking';
    public const string CART = 'dev.ucp.shopping.cart:manage';
    public const string CHECKOUT = 'dev.ucp.shopping.checkout:manage';
    public const string ORDERS = 'dev.ucp.shopping.order:read';
    /** Every scope a buyer can allow. */
    public const array SCOPES = [self::CART, self::CHECKOUT, self::ORDERS];

    /** What a request with a buyer's token needs to have been allowed, by operation; the catalogue needs nothing. */
    public const array NEEDS = [
        'create_cart' => self::CART,
        'get_cart' => self::CART,
        'update_cart' => self::CART,
        'cancel_cart' => self::CART,
        'create_checkout' => self::CHECKOUT,
        'get_checkout' => self::CHECKOUT,
        'update_checkout' => self::CHECKOUT,
        'complete_checkout' => self::CHECKOUT,
        'cancel_checkout' => self::CHECKOUT,
        'get_order' => self::ORDERS,
    ];

    private const int CODE_SECONDS = 600;
    private const int ACCESS_SECONDS = 3600;
    private const int REFRESH_SECONDS = 30 * 86400;
    private const int PARALLEL_REFRESH_SECONDS = 60;
    /** How often a link's last use is written. */
    private const int USED_EVERY = 300;
    private const string ACCESS = '/^ual_[a-f0-9]{48}$/D';
    private const string REFRESH = '/^url_[a-f0-9]{48}$/D';

    public function __construct(
        private AgentCommerceSwitch $switch,
        private AgentLinkSettings $settings,
        private LinkEndpoints $endpoints,
        private AgentEndpoints $shop,
        private AgentLinkRepository $links,
        private LinkCodes $codes,
        private OAuthServer $clients,
        private ShopManagers $staff,
        private ClockInterface $clock,
        private Transactions $transactions,
        private LinkedAccounts $accounts,
    ) {}

    /** Whether a buyer can link here now: agents buy here, the owner allows linking, and the site has an issuer. */
    public function on(): bool
    {
        return $this->switch->on() && $this->settings->on() && $this->endpoints->issuer() !== null;
    }

    /** The issuer, where linking is on. */
    public function issuer(): ?string
    {
        return $this->on() ? $this->endpoints->issuer() : null;
    }

    /**
     * The authorization server's metadata (RFC 8414), with what UCP asks to be there.
     *
     * @return array<string, mixed>
     */
    public function metadata(): array
    {
        return [
            'issuer' => $this->endpoints->issuer(),
            'authorization_endpoint' => $this->endpoints->authorization(),
            'token_endpoint' => $this->endpoints->token(),
            'revocation_endpoint' => $this->endpoints->revocation(),
            'scopes_supported' => self::SCOPES,
            'response_types_supported' => ['code'],
            'response_modes_supported' => ['query'],
            'grant_types_supported' => ['authorization_code', 'refresh_token'],
            'token_endpoint_auth_methods_supported' => ['none'],
            'revocation_endpoint_auth_methods_supported' => ['none'],
            'code_challenge_methods_supported' => ['S256'],
            'client_id_metadata_document_supported' => true,
            'authorization_response_iss_parameter_supported' => true,
        ];
    }

    /**
     * The UCP endpoints' protected resource metadata (RFC 9728).
     *
     * @return array<string, mixed>
     */
    public function protectedResource(): array
    {
        return [
            'resource' => $this->shop->rest(),
            'authorization_servers' => [$this->endpoints->issuer()],
            'scopes_supported' => self::SCOPES,
            'bearer_methods_supported' => ['header'],
        ];
    }

    /**
     * Checks a request to link. An error that must not be sent on (an unknown platform, an address it did not
     * register) is not redirectable; any other goes back to the platform.
     *
     * @param array<array-key, mixed> $query
     *
     * @throws OAuthError
     */
    public function authorization(array $query): LinkRequest
    {
        if (!$this->on()) {
            throw new OAuthError('temporarily_unavailable', 'This shop does not link accounts.', 503);
        }
        $clientId = \is_string($query['client_id'] ?? null) ? $query['client_id'] : '';
        $platform = $this->platformOf($clientId);
        // The host is looked up in the owner's list before anything is fetched: nobody else makes the shop fetch.
        $client = $platform === null ? null : $this->clients->client($clientId);
        if ($platform === null || $client === null) {
            throw new OAuthError('invalid_client', 'The shop\'s owner has not allowed this platform to link accounts.');
        }
        $redirect = \is_string($query['redirect_uri'] ?? null) ? $query['redirect_uri'] : null;
        if ($redirect === null || !OAuthServer::registered($redirect, $client->redirectUris)) {
            throw new OAuthError('invalid_request', 'This platform did not register that redirect address.');
        }
        $state = \is_string($query['state'] ?? null) ? $query['state'] : null;
        if (($query['response_type'] ?? null) !== 'code') {
            throw new OAuthError('unsupported_response_type', 'The shop answers response_type "code" only.', 400, true, $redirect, $state);
        }
        $challenge = $query['code_challenge'] ?? null;
        if (!\is_string($challenge) || preg_match('/^[A-Za-z0-9_-]{43,128}$/D', $challenge) !== 1 || ($query['code_challenge_method'] ?? null) !== 'S256') {
            throw new OAuthError('invalid_request', 'PKCE is required: a code_challenge with method S256.', 400, true, $redirect, $state);
        }
        $asked = \is_string($query['scope'] ?? null) && trim($query['scope']) !== '' ? preg_split('/ +/', trim($query['scope'])) : self::SCOPES;
        $scopes = array_values(array_intersect(self::SCOPES, \is_array($asked) ? $asked : []));
        if ($scopes === [] || \count($scopes) !== \count(array_unique(\is_array($asked) ? $asked : []))) {
            throw new OAuthError('invalid_scope', 'The shop gives these scopes: ' . implode(', ', self::SCOPES) . '.', 400, true, $redirect, $state);
        }

        return new LinkRequest($clientId, $platform, $client->name, $redirect, $challenge, $state, $scopes);
    }

    /** Whether this account can be linked: a customer's, not one of the shop's staff. */
    public function linkable(int $userId): bool
    {
        return $userId > 0 && !$this->staff->manages($userId);
    }

    /** The buyer said yes: the address to send them back to, with a code. */
    public function approve(LinkRequest $request, int $customerId): string
    {
        if (!$this->linkable($customerId)) {
            return $this->deny($request);
        }
        $code = $this->codes->issue([
            'client' => $request->clientId,
            'redirect' => $request->redirectUri,
            'challenge' => $request->codeChallenge,
            'customer' => $customerId,
            'scopes' => $request->scopes,
            'issued' => $this->clock->now()->getTimestamp(),
        ], self::CODE_SECONDS);

        return self::with($request->redirectUri, ['code' => $code] + $this->returned($request->state));
    }

    /** The buyer said no. */
    public function deny(LinkRequest $request): string
    {
        return self::with($request->redirectUri, ['error' => 'access_denied', 'error_description' => 'The buyer said no.'] + $this->returned($request->state));
    }

    /** Where to send a redirectable error; null for one that stays on the shop's page. */
    public function refusal(OAuthError $error): ?string
    {
        if (!$error->redirectable || $error->redirectUri === null) {
            return null;
        }

        return self::with($error->redirectUri, $error->toArray() + $this->returned($error->state));
    }

    /**
     * The token endpoint's answer: the tokens, or the error as RFC 6749 words it, with its status.
     *
     * @param array<array-key, mixed> $form
     *
     * @return array{int, array<string, mixed>}
     */
    public function tokenAnswer(#[\SensitiveParameter] array $form): array
    {
        try {
            if (!$this->on()) {
                throw new OAuthError('temporarily_unavailable', 'This shop does not link accounts.', 503);
            }
            $clientId = \is_string($form['client_id'] ?? null) ? $form['client_id'] : '';
            if ($this->platformOf($clientId) === null) {
                throw new OAuthError('invalid_client', 'The shop\'s owner has not allowed this platform to link accounts.', 401);
            }

            return [200, match ($form['grant_type'] ?? null) {
                'authorization_code' => $this->exchange($form, $clientId),
                'refresh_token' => $this->refresh($form, $clientId),
                default => throw new OAuthError('unsupported_grant_type', 'The shop takes authorization_code and refresh_token.'),
            }];
        } catch (OAuthError $e) {
            return [$e->status, $e->toArray()];
        }
    }

    /**
     * Revocation (RFC 7009): either token of a link ends the link, as it has one pair. A token the shop has not
     * is answered the same: there is nothing to tell.
     *
     * @param array<array-key, mixed> $form
     */
    public function revoke(#[\SensitiveParameter] array $form): void
    {
        $token = \is_string($form['token'] ?? null) ? $form['token'] : '';
        $clientId = \is_string($form['client_id'] ?? null) ? $form['client_id'] : '';
        $hash = IssuedTokens::digest($token);
        $this->transactions->run(function () use ($token, $hash, $clientId): void {
            $link = match (true) {
                preg_match(self::ACCESS, $token) === 1 => $this->links->withAccessHash($hash),
                preg_match(self::REFRESH, $token) === 1 => $this->links->forRefresh($hash),
                default => null,
            };
            if ($link !== null && $link->clientId() === $clientId) {
                $this->links->remove($link);
            }
        });
    }

    /**
     * Whom an access token acts for; null for one the shop has not, that ran out, or whose link no longer holds:
     * linking switched off, the platform off the owner's list, the account one of the staff's now, its links ended.
     */
    public function authenticate(#[\SensitiveParameter] string $accessToken): ?LinkedBuyer
    {
        if (preg_match(self::ACCESS, $accessToken) !== 1 || !$this->on()) {
            return null;
        }
        $link = $this->links->withAccessHash(IssuedTokens::digest($accessToken));
        $now = $this->clock->now();
        if ($link === null || $link->accessExpiresAt() <= $now || !\in_array($link->platform(), $this->settings->platforms(), true) || !$this->linkable($link->customerId())
            || !$this->accounts->holds($link->customerId(), self::before($link->accessExpiresAt(), self::ACCESS_SECONDS))) {
            return null;
        }
        if ($link->used($now, self::USED_EVERY)) {
            $this->transactions->run(function () use ($link): void {
                $this->links->save($link);
            });
        }

        return new LinkedBuyer($link->id(), $link->customerId(), $link->platform(), $link->scopes());
    }

    /**
     * The platforms a customer linked, for their account page.
     *
     * @return list<array{id: int, platform: string, scopes: list<string>, linked_at: string, last_used_at: ?string}>
     */
    public function ofCustomer(int $customerId): array
    {
        return array_map(static fn(AgentLink $link): array => [
            'id' => $link->id(),
            'platform' => $link->platform(),
            'scopes' => $link->scopes(),
            'linked_at' => $link->createdAt()->format(\DATE_ATOM),
            'last_used_at' => $link->lastUsedAt()?->format(\DATE_ATOM),
        ], array_values(array_filter($this->links->ofCustomer($customerId), fn(AgentLink $link): bool => $this->accounts->holds($customerId, self::before($link->refreshExpiresAt(), self::REFRESH_SECONDS)))));
    }

    /** The customer unlinks one of their platforms. */
    public function unlink(int $customerId, int $linkId): bool
    {
        return $this->transactions->run(function () use ($customerId, $linkId): bool {
            $link = $this->links->find($linkId);
            if ($link === null || $link->customerId() !== $customerId) {
                return false;
            }
            $this->links->remove($link);

            return true;
        });
    }

    /**
     * Ends every link of an account: its password changed, or it is gone. What was given for it until now, a code not
     * used yet or a token of another site of the network, holds no more either.
     */
    public function endOf(int $customerId): int
    {
        return $this->transactions->run(function () use ($customerId): int {
            $this->accounts->endAt($customerId, $this->clock->now());

            return $this->links->removeOfCustomer($customerId);
        });
    }

    /** Ends the links of platforms the owner no longer names. */
    public function keepOnly(): int
    {
        return $this->transactions->run(fn(): int => $this->links->removeOutside($this->settings->platforms()));
    }

    /** Daily: forgets the links nothing can use any more, their refresh token having run out. */
    public function forgetOld(): int
    {
        return $this->transactions->run(fn(): int => $this->links->removeExpired($this->clock->now()));
    }

    /**
     * @param array<array-key, mixed> $form
     *
     * @return array<string, mixed>
     */
    private function exchange(#[\SensitiveParameter] array $form, string $clientId): array
    {
        $code = \is_string($form['code'] ?? null) ? $form['code'] : '';
        $grant = $code === '' ? null : $this->codes->redeem($code);
        $spent = $grant === null && $code !== '' ? $this->codes->spent($code) : null;
        if ($spent !== null) {
            // The code came back after it was used: someone else has it, so the link it made ends too.
            // Kept although the request is refused below: it is what the refusal is for.
            $this->transactions->run(function () use ($spent): void {
                $made = $this->links->forPair($spent['customer'], $spent['client']);
                if ($made !== null) {
                    $this->links->remove($made);
                }
            });
        }
        if ($grant === null || $grant['client'] !== $clientId) {
            throw new OAuthError('invalid_grant', 'The code is not one the shop gave this platform, or it ran out or was used.');
        }
        if (($form['redirect_uri'] ?? null) !== $grant['redirect']) {
            throw new OAuthError('invalid_grant', 'The redirect_uri is not the one the code was given for.');
        }
        $verifier = $form['code_verifier'] ?? null;
        if (!\is_string($verifier) || preg_match('/^[A-Za-z0-9._~-]{43,128}$/D', $verifier) !== 1
            || !hash_equals($grant['challenge'], rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='))) {
            throw new OAuthError('invalid_grant', 'The code_verifier does not match the code_challenge.');
        }
        // The moment the tokens are given, taken before the account is asked about: links ended meanwhile end them too.
        $now = $this->clock->now();
        if (!$this->linkable($grant['customer']) || !$this->accounts->holds($grant['customer'], new \DateTimeImmutable('@' . $grant['issued']))) {
            throw new OAuthError('invalid_grant', 'This account cannot be linked.');
        }
        [$access, $refresh] = [self::secret('ual_'), self::secret('url_')];
        $platform = (string) $this->platformOf($clientId);
        $scopes = $this->transactions->run(function () use ($grant, $clientId, $platform, $access, $refresh, $now): array {
            // Allowed again for more, the link keeps what it had (incremental authorization).
            $had = $this->links->forPair($grant['customer'], $clientId)?->scopes() ?? [];
            $scopes = array_values(array_intersect(self::SCOPES, [...$had, ...$grant['scopes']]));
            $this->links->grant($grant['customer'], $clientId, $platform, $scopes, IssuedTokens::issued($access, $refresh, $now, self::ACCESS_SECONDS, self::REFRESH_SECONDS), $now);

            return $scopes;
        });

        return self::answer($access, $refresh, $scopes);
    }

    /**
     * @param array<array-key, mixed> $form
     *
     * @return array<string, mixed>
     */
    private function refresh(#[\SensitiveParameter] array $form, string $clientId): array
    {
        $given = \is_string($form['refresh_token'] ?? null) ? $form['refresh_token'] : '';
        $unknown = new OAuthError('invalid_grant', 'The refresh token is not one the shop gave this platform, or it ran out or was used.');
        if (preg_match(self::REFRESH, $given) !== 1) {
            throw $unknown;
        }
        $hash = IssuedTokens::digest($given);
        // The link's row is locked until the answer is written, so two refreshes run one after the other; a
        // refusal is returned, not thrown, so what the transaction ended is kept.
        $answer = $this->transactions->run(function () use ($hash, $clientId, $unknown): array|OAuthError {
            $now = $this->clock->now();
            $link = $this->links->forRefresh($hash);
            if ($link === null || $link->clientId() !== $clientId) {
                return $unknown;
            }
            if (!$link->refreshes($hash)) {
                if ($link->replacedJustNow($hash, $now, self::PARALLEL_REFRESH_SECONDS)) {
                    return new OAuthError('invalid_grant', 'The refresh token was just used by another request; use the tokens it gave.');
                }
                // A refresh token replaced a while ago comes again: it leaked, or the platform lost the new one.
                $this->links->remove($link);

                return new OAuthError('invalid_grant', 'The refresh token was used already; the shop ended this link. The buyer links again.');
            }
            if ($link->refreshExpiresAt() <= $now || !$this->linkable($link->customerId())
                || !$this->accounts->holds($link->customerId(), self::before($link->refreshExpiresAt(), self::REFRESH_SECONDS))) {
                return $unknown;
            }
            [$access, $refresh] = [self::secret('ual_'), self::secret('url_')];
            $link->rotate(IssuedTokens::issued($access, $refresh, $now, self::ACCESS_SECONDS, self::REFRESH_SECONDS), $now);
            $this->links->save($link);

            return self::answer($access, $refresh, $link->scopes());
        });
        if ($answer instanceof OAuthError) {
            throw $answer;
        }

        return $answer;
    }

    /** The platform a client id belongs to, its host, when the owner named it; null otherwise. */
    private function platformOf(string $clientId): ?string
    {
        if (!str_starts_with($clientId, 'https://') || \strlen($clientId) > 255) {
            return null;
        }
        $host = parse_url($clientId, \PHP_URL_HOST);
        $host = \is_string($host) ? strtolower($host) : '';

        return \in_array($host, $this->settings->platforms(), true) ? $host : null;
    }

    /**
     * What every answer of the authorization page carries back: the state, and who answers (RFC 9207).
     *
     * @return array<string, string>
     */
    private function returned(?string $state): array
    {
        return array_filter(['state' => $state, 'iss' => $this->endpoints->issuer()], static fn(?string $value): bool => $value !== null);
    }

    /**
     * @param list<string> $scopes
     *
     * @return array<string, mixed>
     */
    private static function answer(#[\SensitiveParameter] string $access, #[\SensitiveParameter] string $refresh, array $scopes): array
    {
        return ['access_token' => $access, 'token_type' => 'Bearer', 'expires_in' => self::ACCESS_SECONDS, 'refresh_token' => $refresh, 'scope' => implode(' ', $scopes)];
    }

    /**
     * @param array<string, string> $parameters
     */
    private static function with(string $uri, array $parameters): string
    {
        return $uri . (str_contains($uri, '?') ? '&' : '?') . http_build_query($parameters, '', '&', \PHP_QUERY_RFC3986);
    }

    /** When a token that runs out then was given. */
    private static function before(\DateTimeImmutable $end, int $seconds): \DateTimeImmutable
    {
        return $end->modify('-' . $seconds . ' seconds');
    }

    private static function secret(string $prefix): string
    {
        return $prefix . bin2hex(random_bytes(24));
    }
}
