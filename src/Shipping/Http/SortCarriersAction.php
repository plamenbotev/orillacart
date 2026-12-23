<?php

declare(strict_types=1);

namespace OrillaCart\Shipping\Http;

use OrillaCart\Shared\Http\Input\RequestMapper;
use OrillaCart\Shared\Http\Output\JsonResponder;
use OrillaCart\Shared\Http\Routing\Route;
use OrillaCart\Shared\Http\Routing\Tool;
use OrillaCart\Shared\Security\Capability;
use OrillaCart\Shipping\Application\CarrierService;
use OrillaCart\Shipping\Application\Dto\SortCarriers;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/** Puts the carriers in the order checkout shows them. */
#[Tool(risk: Tool::CHANGES)]
#[Route('/carrier-order', methods: ['PUT'], capability: Capability::SETTINGS)]
final readonly class SortCarriersAction implements RequestHandlerInterface
{
    public function __construct(
        private CarrierService $carriers,
        private RequestMapper $input,
        private JsonResponder $responder,
    ) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return $this->responder->ok($this->carriers->sort($this->input->body($request, SortCarriers::class)));
    }
}
