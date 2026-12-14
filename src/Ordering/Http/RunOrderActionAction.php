<?php

declare(strict_types=1);

namespace OrillaCart\Ordering\Http;

use OrillaCart\Ordering\Application\OrderActions;
use OrillaCart\Shared\Http\Input\PathParameter;
use OrillaCart\Shared\Http\Output\JsonResponder;
use OrillaCart\Shared\Http\Routing\Route;
use OrillaCart\Shared\Http\Routing\Tool;
use OrillaCart\Shared\Http\Security\Authorization;
use OrillaCart\Shared\Security\Capability;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Runs an action an add-on offers for an order, and notes its answer in the order's history. What it does is up to the
 * add-on, so the assistant asks whenever the owner wants to be asked about any risk.
 */
#[Tool(risk: Tool::CODE)]
#[Route('/orders/{id}/actions/{action}', methods: ['POST'], capability: Capability::MANAGE_SHOP, requirements: ['id' => '\d+', 'action' => '[a-z][a-z0-9_]{0,39}'])]
final readonly class RunOrderActionAction implements RequestHandlerInterface
{
    public function __construct(
        private OrderActions $actions,
        private Authorization $authorization,
        private JsonResponder $responder,
    ) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return $this->responder->ok($this->actions->run(PathParameter::id($request), PathParameter::string($request, 'action'), $this->authorization->userId()));
    }
}
