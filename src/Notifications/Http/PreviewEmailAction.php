<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Http;

use OrillaCart\Notifications\Application\Dto\PreviewEmail;
use OrillaCart\Notifications\Application\EmailEditor;
use OrillaCart\Notifications\Application\EmailNotWritten;
use OrillaCart\Shared\Http\Input\PathParameter;
use OrillaCart\Shared\Http\Input\RequestMapper;
use OrillaCart\Shared\Http\Output\JsonResponder;
use OrillaCart\Shared\Http\Routing\Route;
use OrillaCart\Shared\Security\Capability;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/** An email as it would go, saved or as it is being written; when a template it shows fails, why (422). */
#[Route('/emails/{name}/preview', methods: ['POST'], capability: Capability::SETTINGS, requirements: ['name' => '[a-z0-9_-]+'], changes: false)]
final readonly class PreviewEmailAction implements RequestHandlerInterface
{
    public function __construct(
        private EmailEditor $editor,
        private RequestMapper $input,
        private JsonResponder $responder,
    ) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        try {
            return $this->responder->ok($this->editor->preview(PathParameter::string($request, 'name'), $this->input->body($request, PreviewEmail::class)));
        } catch (EmailNotWritten $e) {
            return $this->responder->error(422, 'orillacart_template_failed', $e->getPrevious()?->getMessage() ?? $e->getMessage());
        }
    }
}
