<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Http;

use OrillaCart\Notifications\Application\Dto\EmailTemplateQuery;
use OrillaCart\Notifications\Application\EmailTemplateEditor;
use OrillaCart\Shared\Http\Input\PathParameter;
use OrillaCart\Shared\Http\Input\RequestMapper;
use OrillaCart\Shared\Http\Output\JsonResponder;
use OrillaCart\Shared\Http\Routing\Route;
use OrillaCart\Shared\Security\Capability;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/** One email template's source, as the shop edited it or from its file, with the file's own; nothing changes. */
#[Route('/email-templates/{name}', methods: ['GET'], capability: Capability::VIEW_SETTINGS, requirements: ['name' => '[a-z_-]+'])]
final readonly class ShowEmailTemplateAction implements RequestHandlerInterface
{
    public function __construct(
        private EmailTemplateEditor $editor,
        private RequestMapper $input,
        private JsonResponder $responder,
    ) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return $this->responder->ok($this->editor->template(PathParameter::string($request, 'name'), $this->input->query($request, EmailTemplateQuery::class)));
    }
}
