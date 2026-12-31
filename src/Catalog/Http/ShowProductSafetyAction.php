<?php

declare(strict_types=1);

namespace OrillaCart\Catalog\Http;

use OrillaCart\Catalog\Application\Dto\ProductSafetyView;
use OrillaCart\Catalog\Application\ProductSafety;
use OrillaCart\Shared\Http\Input\PathParameter;
use OrillaCart\Shared\Http\Output\JsonResponder;
use OrillaCart\Shared\Http\Routing\Route;
use OrillaCart\Shared\I18n\Translations;
use OrillaCart\Shared\Security\Capability;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Who made a product and who answers for it in the EU, whether the product, its brand, its category or the shop's
 * default says so, and what it lacks of what the EU's product safety rules ask an offer to show; nothing changes.
 */
#[Route('/products/{id}/safety', methods: ['GET'], capability: Capability::VIEW_CATALOG, requirements: ['id' => '\d+'])]
final readonly class ShowProductSafetyAction implements RequestHandlerInterface
{
    public function __construct(
        private ProductSafety $safety,
        private Translations $translations,
        private JsonResponder $responder,
    ) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return $this->responder->ok(ProductSafetyView::of($this->safety->ofProduct(PathParameter::id($request)), $this->translations->text(...)));
    }
}
