<?php

declare(strict_types=1);

namespace OrillaCart\Forms\Http;

use OrillaCart\Forms\Application\FormService;
use OrillaCart\Shared\Http\Output\JsonResponder;
use OrillaCart\Shared\Http\Routing\Route;
use OrillaCart\Shared\Security\Capability;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/** The shop's forms of extra fields for product pages and checkout, in their order; nothing changes. */
#[Route('/forms', methods: ['GET'], capability: Capability::VIEW_SETTINGS)]
final readonly class ListFormsAction implements RequestHandlerInterface
{
    public function __construct(
        private FormService $forms,
        private JsonResponder $responder,
    ) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return $this->responder->ok($this->forms->forms());
    }
}
