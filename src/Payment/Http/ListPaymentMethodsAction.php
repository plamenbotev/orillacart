<?php

declare(strict_types=1);

namespace OrillaCart\Payment\Http;

use OrillaCart\Payment\Application\PaymentMethodService;
use OrillaCart\Shared\Http\Output\JsonResponder;
use OrillaCart\Shared\Http\Routing\Route;
use OrillaCart\Shared\Security\Capability;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/** Lists the shop's payment methods, on or off, in checkout order, with their settings; nothing changes. */
#[Route('/payment-methods', methods: ['GET'], capability: Capability::VIEW_SETTINGS)]
final readonly class ListPaymentMethodsAction implements RequestHandlerInterface
{
    public function __construct(
        private PaymentMethodService $methods,
        private JsonResponder $responder,
    ) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return $this->responder->ok($this->methods->methods());
    }
}
