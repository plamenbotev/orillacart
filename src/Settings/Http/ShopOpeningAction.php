<?php

declare(strict_types=1);

namespace OrillaCart\Settings\Http;

use OrillaCart\Settings\Application\ShopOpening;
use OrillaCart\Shared\Http\Output\JsonResponder;
use OrillaCart\Shared\Http\Routing\Route;
use OrillaCart\Shared\Http\Routing\Tool;
use OrillaCart\Shared\Security\Capability;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/** Whether visitors see "Opening soon" (GET); PUT opens the shop, DELETE shows "Opening soon" again. */
#[Tool(method: 'GET', name: 'show_shop_opening', area: 'Storefront', description: 'Whether visitors see "Opening soon" instead of the shop; shop managers always see the real shop.')]
#[Tool(method: 'PUT', name: 'open_shop', risk: Tool::OPENING, area: 'Storefront', description: 'Opens the shop to visitors: "Opening soon" goes and anyone can order.')]
#[Tool(method: 'DELETE', name: 'show_opening_soon', risk: Tool::OPENING, area: 'Storefront', description: 'Shows visitors "Opening soon" again, so only shop managers can order until the shop opens.')]
#[Route('/opening', methods: ['GET', 'PUT', 'DELETE'], capability: Capability::SETTINGS, looking: Capability::VIEW_SETTINGS)]
final readonly class ShopOpeningAction implements RequestHandlerInterface
{
    public function __construct(
        private ShopOpening $opening,
        private JsonResponder $responder,
    ) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        match ($request->getMethod()) {
            'PUT' => $this->opening->open(),
            'DELETE' => $this->opening->close(),
            default => null,
        };

        return $this->responder->ok(['opens_soon' => $this->opening->opensSoon()]);
    }
}
