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

/** Goes back to the plugin's email; the shop's own, with its translations, is gone. Answers with the plugin's. */
#[Route('/emails/{name}', methods: ['DELETE'], capability: Capability::SETTINGS, requirements: ['name' => '[a-z0-9_-]+'])]
final readonly class ResetEmailAction implements RequestHandlerInterface
{
    public function __construct(
        private EmailEditor $editor,
        private JsonResponder $responder,
    ) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return $this->responder->ok($this->editor->reset(PathParameter::string($request, 'name')));
    }
}
