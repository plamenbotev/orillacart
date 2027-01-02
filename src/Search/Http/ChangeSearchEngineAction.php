<?php

declare(strict_types=1);

namespace OrillaCart\Search\Http;

use OrillaCart\Search\Application\AddressRight;
use OrillaCart\Search\Application\Dto\ChangeSearchEngine;
use OrillaCart\Search\Application\SearchEngines;
use OrillaCart\Shared\Http\HttpException;
use OrillaCart\Shared\Http\Input\RequestMapper;
use OrillaCart\Shared\Http\Output\JsonResponder;
use OrillaCart\Shared\Http\Routing\Route;
use OrillaCart\Shared\Http\Routing\Tool;
use OrillaCart\Shared\Http\Security\Authorization;
use OrillaCart\Shared\Security\Capability;
use OrillaCart\Shared\Security\ServerOperator;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Switches the search engine after checking OpenSearch answers; the view says what the check found. Pointing the
 * shop at an OpenSearch server is the site administrator's (`manage_options`): the shop sends the address requests
 * and reads the answers, and calls it only where it is a public address. An address on the server's own network is
 * saved by whoever runs the server, which on a network of sites is the network's administrator
 * (`manage_network_options`), not a site's. A shop manager switches back to the database search, which keeps the
 * administrator's connection (address, user, password) as it was.
 */
#[Tool(risk: Tool::CHANGES)]
#[Route('/search-engine', methods: ['PUT'], capability: Capability::SETTINGS)]
final readonly class ChangeSearchEngineAction implements RequestHandlerInterface
{
    public function __construct(
        private SearchEngines $engines,
        private RequestMapper $input,
        private JsonResponder $responder,
        private Authorization $authorization,
    ) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $command = $this->input->body($request, ChangeSearchEngine::class);
        $may = match (true) {
            $this->authorization->isGranted(ServerOperator::RIGHT) => AddressRight::ServerNetwork,
            $this->authorization->isGranted('manage_options') => AddressRight::PublicOnly,
            default => AddressRight::None,
        };
        if ($command->engine === 'opensearch' && !$may->names()) {
            throw new HttpException(403, 'orillacart_search_engine_forbidden', 'Only the site\'s administrator points the shop at an OpenSearch server.');
        }

        return $this->responder->ok($this->engines->change($command, $may));
    }
}
