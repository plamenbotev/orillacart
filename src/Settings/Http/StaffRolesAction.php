<?php

declare(strict_types=1);

namespace OrillaCart\Settings\Http;

use OrillaCart\Settings\Application\StaffRoleEditor;
use OrillaCart\Shared\Http\Output\JsonResponder;
use OrillaCart\Shared\Http\Routing\Route;
use OrillaCart\Shared\Http\Routing\Tool;
use OrillaCart\Shared\Security\Capability;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * The shop's staff roles and the rights each holds (design 78): GET lists them with the rights there are; POST
 * makes a role of the owner's; PUT changes a role's name and rights; DELETE removes one the owner made, once
 * nobody has it; POST …/restore puts a shipped role back as shipped. A full manager's, logged in: who may do what
 * in the shop is not for a key to say.
 */
#[Tool(leftOut: 'Staff roles are changed by a full shop manager logged in, never with a key.')]
#[Route('/staff-roles', methods: ['GET', 'POST'], capability: Capability::MANAGE_SHOP)]
#[Route('/staff-roles/{slug}', methods: ['PUT', 'DELETE'], capability: Capability::MANAGE_SHOP, requirements: ['slug' => '[a-z0-9_]{1,60}'])]
#[Route('/staff-roles/{slug}/restore', methods: ['POST'], capability: Capability::MANAGE_SHOP, requirements: ['slug' => '[a-z0-9_]{1,60}'])]
final readonly class StaffRolesAction implements RequestHandlerInterface
{
    public function __construct(private StaffRoleEditor $roles, private JsonResponder $responder) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        $name = \is_array($body) && \is_string($body['name'] ?? null) ? $body['name'] : '';
        $rights = \is_array($body) && \is_array($body['rights'] ?? null) ? array_values($body['rights']) : [];
        $slug = $request->getAttribute('slug');
        $slug = \is_string($slug) ? $slug : null;
        match (true) {
            $slug === null && $request->getMethod() === 'POST' => $this->roles->add($name, $rights),
            $slug !== null && $request->getMethod() === 'PUT' => $this->roles->change($slug, $name, $rights),
            $slug !== null && $request->getMethod() === 'DELETE' => $this->roles->remove($slug),
            $slug !== null && $request->getMethod() === 'POST' => $this->roles->restore($slug),
            default => null,
        };

        return $this->responder->ok($this->roles->all());
    }
}
