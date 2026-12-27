<?php

declare(strict_types=1);

namespace OrillaCart\Payment\Http;

use OrillaCart\Shared\Http\HttpException;
use OrillaCart\Shared\Http\Output\RedirectResponder;
use OrillaCart\Shared\Http\Routing\Route;
use OrillaCart\Shared\Http\Security\ClientAddress;
use OrillaCart\Shared\Http\Security\RateLimiter;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Some providers send customers back with a form posted from their own page. The browser is sent on to the same
 * address by a link, where the return is read as any other: its signature is checked there, and the provider's
 * fields, which a customer can write, are not read at all. Nothing is changed here, so a post from another site,
 * which this always is, does no more than that link would.
 */
#[Route('/payments/{gateway}/return', methods: ['POST'], capability: Route::PUBLIC, requirements: ['gateway' => '[a-z][a-z0-9_]{0,39}'], signed: true, changes: false, anyOrigin: true)]
#[Route('/payments/{gateway}/cancel', methods: ['POST'], capability: Route::PUBLIC, requirements: ['gateway' => '[a-z][a-z0-9_]{0,39}'], signed: true, changes: false, anyOrigin: true)]
final readonly class PaymentPostBackAction implements RequestHandlerInterface
{
    public function __construct(
        private RedirectResponder $redirect,
        private RateLimiter $limits,
    ) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $wait = $this->limits->hit('payment_notifications', 'ip:' . ClientAddress::of($request->getServerParams()));
        if ($wait !== null) {
            throw new HttpException(429, 'orillacart_too_many_requests', 'That was a lot at once. Wait a little, then try again.', ['retry_after' => $wait]);
        }

        return $this->redirect->to((string) $request->getUri());
    }
}
