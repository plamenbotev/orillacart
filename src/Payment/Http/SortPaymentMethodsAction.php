<?php

declare(strict_types=1);

namespace OrillaCart\Payment\Http;

use OrillaCart\Payment\Application\Dto\SortPaymentMethods;
use OrillaCart\Payment\Application\PaymentMethodService;
use OrillaCart\Shared\Http\Input\RequestMapper;
use OrillaCart\Shared\Http\Output\JsonResponder;
use OrillaCart\Shared\Http\Routing\Route;
use OrillaCart\Shared\Http\Routing\Tool;
use OrillaCart\Shared\Security\Capability;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/** Puts the ways to pay in the order checkout shows them. */
#[Tool(risk: Tool::CHANGES)]
#[Route('/payment-method-order', methods: ['PUT'], capability: Capability::SETTINGS)]
final readonly class SortPaymentMethodsAction implements RequestHandlerInterface
{
    public function __construct(
        private PaymentMethodService $methods,
        private RequestMapper $input,
        private JsonResponder $responder,
    ) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return $this->responder->ok($this->methods->sort($this->input->body($request, SortPaymentMethods::class)));
    }
}
