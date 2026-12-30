<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Http;

use OrillaCart\Notifications\Application\EmailEditor;
use OrillaCart\Shared\Http\Input\PathParameter;
use OrillaCart\Shared\Http\Output\JsonResponder;
use OrillaCart\Shared\Http\Routing\Route;
use OrillaCart\Shared\Security\Capability;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/** What one email says, as subject and pieces, with the values, places and parts it may show; nothing changes. */
#[Route('/emails/{name}', methods: ['GET'], capability: Capability::VIEW_SETTINGS, requirements: ['name' => '[a-z0-9_-]+'])]
final readonly class ShowEmailAction implements RequestHandlerInterface
{
    public function __construct(
        private EmailEditor $editor,
        private JsonResponder $responder,
    ) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return $this->responder->ok($this->editor->email(PathParameter::string($request, 'name')));
    }
}
