<?php

declare(strict_types=1);

namespace OrillaCart\Catalog\Http;

use OrillaCart\Catalog\Application\Dto\StockHistoryQuery;
use OrillaCart\Catalog\Application\StockHistory;
use OrillaCart\Shared\Http\Input\RequestMapper;
use OrillaCart\Shared\Http\Output\JsonResponder;
use OrillaCart\Shared\Http\Routing\Route;
use OrillaCart\Shared\Security\Capability;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Every move of a stock level, newest first, with who made it and why, and the totals in and out; a product, stockroom,
 * order, reason or time narrows it. Nothing changes.
 */
#[Route('/stock-history', methods: ['GET'], capability: Capability::VIEW_CATALOG)]
final readonly class StockHistoryAction implements RequestHandlerInterface
{
    public function __construct(
        private StockHistory $history,
        private RequestMapper $input,
        private JsonResponder $responder,
    ) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return $this->responder->ok($this->history->history($this->input->query($request, StockHistoryQuery::class)));
    }
}
