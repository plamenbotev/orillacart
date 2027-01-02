<?php

declare(strict_types=1);

namespace OrillaCart\Settings\Http;

use OrillaCart\Settings\Application\Dto\UpdateSettings;
use OrillaCart\Settings\Application\SettingsService;
use OrillaCart\Shared\Http\Input\RequestMapper;
use OrillaCart\Shared\Http\Output\JsonResponder;
use OrillaCart\Shared\Http\Routing\Route;
use OrillaCart\Shared\Http\Routing\Tool;
use OrillaCart\Shared\Security\Capability;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Replaces all the shop's settings in one go: a field left out goes back to its default, so send every one. It can make the shop a catalog without
 * checkout, hide prices, or change where it sells. Whether deleting the plugin also deletes the shop's data (`remove_data_on_uninstall`) is a full
 * shop manager's to change: left out it stays as it is, and a change of it asked by anyone else refuses the whole request.
 */
#[Tool(risk: Tool::OPENING)]
#[Route('/settings', methods: ['PUT'], capability: Capability::SETTINGS)]
final readonly class UpdateSettingsAction implements RequestHandlerInterface
{
    public function __construct(
        private SettingsService $settings,
        private RequestMapper $input,
        private JsonResponder $responder,
    ) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return $this->responder->ok($this->settings->update($this->input->body($request, UpdateSettings::class)));
    }
}
