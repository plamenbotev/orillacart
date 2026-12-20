<?php

declare(strict_types=1);

namespace OrillaCart\Cart\Http;

use OrillaCart\Cart\Application\CartChanges;
use OrillaCart\Cart\Application\CartRetention;
use OrillaCart\Cart\Application\Dto\CartOwner;
use OrillaCart\Cart\Application\Dto\CartResult;
use OrillaCart\Shared\Http\Security\Authorization;
use OrillaCart\Shared\Http\SiteCookies;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * The browser's cart cookie: who owns a cart, and handing out a new token. The cookie is HttpOnly, so scripts
 * cannot read it, and SameSite=Lax, so other sites cannot make the browser change the cart or order from it;
 * Secure on a site served over HTTPS. Every change to the cart gives it again, so a cart in use does not expire
 * in the browser before the shop forgets it. It is set at the site's own cookie path for the host alone
 * (SiteCookies::line(), which the storefront's pages write it with too), so two shops of a network, in folders of one domain or on subdomains, each keep a cart of their own.
 */
final readonly class CartCookie
{
    public const string NAME = CartOwner::COOKIE;

    public function __construct(private Authorization $authorization, private CartChanges $carts) {}

    public function owner(ServerRequestInterface $request): CartOwner
    {
        return CartOwner::fromCookie($request->getCookieParams()[self::NAME] ?? null, $this->authorization->userId());
    }

    /**
     * The owner for a request that changes the cart other than by its lines (its codes at checkout): a visitor's
     * cart the customer logged in with is claimed first, and the token to give() with the answer comes with it, so
     * the browser holds the cart's new token and not one that opens nothing.
     *
     * @return array{CartOwner, ?string}
     */
    public function claimed(ServerRequestInterface $request): array
    {
        $owner = $this->owner($request);
        $token = $this->carts->claim($owner);

        return [$token === null ? $owner : new CartOwner($token, $owner->customerId), $token];
    }

    /** After a change: the new token, or again the one the browser sent, for as long as the shop keeps carts. */
    public function keep(ResponseInterface $response, CartResult $result, ServerRequestInterface $request): ResponseInterface
    {
        return $this->give($response, $result->newToken ?? $this->owner($request)->token, $request);
    }

    public function give(ResponseInterface $response, #[\SensitiveParameter] ?string $token, ServerRequestInterface $request): ResponseInterface
    {
        if ($token === null) {
            return $response;
        }
        return $response->withAddedHeader('Set-Cookie', SiteCookies::line(self::NAME, $token, CartRetention::keepSeconds(), $request->getUri()->getScheme() === 'https'));
    }
}
