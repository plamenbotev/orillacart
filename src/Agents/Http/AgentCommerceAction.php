<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Http;

use OrillaCart\Agents\Application\AgentCommerceSwitch;
use OrillaCart\Agents\Application\AgentEndpoints;
use OrillaCart\Agents\Application\AgentsWork;
use OrillaCart\Agents\Application\Ucp;
use OrillaCart\Shared\Http\HttpException;
use OrillaCart\Shared\Http\Output\JsonResponder;
use OrillaCart\Shared\Http\Routing\Route;
use OrillaCart\Shared\Http\Routing\Tool;
use OrillaCart\Shared\Security\Capability;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/** Shop › Integrations: whether shoppers' agents buy here (design 75), and where they find the shop. */
#[Route('/agent-commerce', methods: ['GET', 'PUT'], capability: Capability::MANAGE_SHOP)]
#[Tool(risk: Tool::OPENING, method: 'PUT', wholeBody: ['on' => 'whether shoppers\' AI agents may buy here, through the Universal Commerce Protocol', 'signatures_required' => 'whether only agents that sign their requests are served; off, a signature is checked when a request has one'])]
final readonly class AgentCommerceAction implements RequestHandlerInterface
{
    public function __construct(
        private AgentCommerceSwitch $switch,
        private AgentEndpoints $endpoints,
        private JsonResponder $responder,
        private AgentsWork $work,
    ) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        if ($request->getMethod() === 'PUT') {
            $body = json_decode((string) $request->getBody(), true);
            $on = \is_array($body) ? ($body['on'] ?? null) : null;
            $signed = \is_array($body) ? ($body['signatures_required'] ?? null) : null;
            if (($on === null && $signed === null) || ($on !== null && !\is_bool($on)) || ($signed !== null && !\is_bool($signed))) {
                throw new HttpException(422, 'orillacart_invalid', 'Say on: true or false, or signatures_required: true or false.');
            }
            if ($on !== null) {
                $this->switch->set($on);
            }
            if ($signed !== null) {
                $this->switch->requireSignatures($signed);
            }
        }

        return $this->responder->exact([
            'on' => $this->switch->on(),
            'signatures_required' => $this->switch->signaturesRequired(),
            'version' => Ucp::VERSION,
            'profile' => $this->endpoints->profile(),
            'rest' => $this->endpoints->rest(),
            'mcp' => $this->endpoints->mcp(),
            // What agents did here lately, and what stopped them (PLAN 695).
            'activity' => $this->work->overview(),
        ]);
    }
}
