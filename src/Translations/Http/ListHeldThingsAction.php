<?php

declare(strict_types=1);

namespace OrillaCart\Translations\Http;

use OrillaCart\Shared\Http\Input\PathParameter;
use OrillaCart\Shared\Http\Input\RequestMapper;
use OrillaCart\Shared\Http\Output\JsonResponder;
use OrillaCart\Shared\Http\Routing\Route;
use OrillaCart\Shared\Security\Capability;
use OrillaCart\Translations\Application\Dto\HeldThingsQuery;
use OrillaCart\Translations\Application\WordLists;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/** The things of a kind that have words to translate, a page at a time: "next" is what to ask for the next page after. */
#[Route('/words/{name}', methods: ['GET'], capability: Capability::VIEW_SETTINGS, requirements: ['name' => '[a-z][a-z0-9_]*'])]
final readonly class ListHeldThingsAction implements RequestHandlerInterface
{
    public function __construct(private WordLists $words, private RequestMapper $input, private JsonResponder $responder) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return $this->responder->ok($this->words->things($this->words->holder(PathParameter::string($request, 'name')), $this->input->query($request, HeldThingsQuery::class)->after));
    }
}
