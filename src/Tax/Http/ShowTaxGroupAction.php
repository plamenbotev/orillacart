<?php

declare(strict_types=1);

namespace OrillaCart\Tax\Http;

use OrillaCart\Shared\Http\Input\PathParameter;
use OrillaCart\Shared\Http\Output\JsonResponder;
use OrillaCart\Shared\Http\Routing\Route;
use OrillaCart\Shared\Security\Capability;
use OrillaCart\Tax\Application\TaxGroupService;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/** Shows one tax group with its rates. */
#[Route('/tax/groups/{id}', methods: ['GET'], capability: Capability::VIEW_SETTINGS, requirements: ['id' => '\d+'])]
final readonly class ShowTaxGroupAction implements RequestHandlerInterface
{
    public function __construct(
        private TaxGroupService $groups,
        private JsonResponder $responder,
    ) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return $this->responder->ok($this->groups->group(PathParameter::id($request)));
    }
}
