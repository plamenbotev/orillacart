<?php

declare(strict_types=1);

namespace OrillaCart\Settings\Http;

use OrillaCart\Settings\Application\SetupState;
use OrillaCart\Shared\Http\Output\JsonResponder;
use OrillaCart\Shared\Http\Routing\Route;
use OrillaCart\Shared\Http\Routing\Tool;
use OrillaCart\Shared\Security\Capability;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/** Whether the setup is finished (GET), and that it is (PUT), so the admin stops offering it. */
#[Tool(method: 'PUT', name: 'finish_setup', unasked: 'only stops the admin offering the setup')]
#[Tool(method: 'GET', name: 'show_setup_finished')]
#[Route('/setup', methods: ['GET', 'PUT'], capability: Capability::SETTINGS, looking: Capability::VIEW_SETTINGS)]
final readonly class SetupAction implements RequestHandlerInterface
{
    public function __construct(
        private SetupState $setup,
        private JsonResponder $responder,
    ) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        if ($request->getMethod() === 'PUT') {
            $this->setup->finish();
        }

        return $this->responder->ok(['finished' => $this->setup->finished()]);
    }
}
