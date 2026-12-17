<?php

declare(strict_types=1);

namespace OrillaCart\Integrations\Http;

use OrillaCart\Integrations\Application\ApiKeys;
use OrillaCart\Shared\Http\Output\JsonResponder;
use OrillaCart\Shared\Http\Routing\Route;
use OrillaCart\Shared\Http\Routing\Tool;
use OrillaCart\Shared\Http\Security\Authorization;
use OrillaCart\Shared\Security\Capability;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/** The staff roles the manager may hold a key to: the shop's, whose every right they hold themselves. */
#[Tool(leftOut: 'API keys are made and revoked by a shop manager logged in, never with a key.')]
#[Route('/api-keys/roles', methods: ['GET'], capability: Capability::VIEW_EXTENSIONS)]
final readonly class ListKeyRolesAction implements RequestHandlerInterface
{
    public function __construct(
        private ApiKeys $keys,
        private Authorization $authorization,
        private JsonResponder $responder,
    ) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return $this->responder->ok(['roles' => $this->keys->roles($this->authorization->userId() ?? 0)]);
    }
}
