<?php

declare(strict_types=1);

namespace OrillaCart\Translations\Http;

use OrillaCart\Shared\Http\Input\PathParameter;
use OrillaCart\Shared\Http\Output\JsonResponder;
use OrillaCart\Shared\Http\Routing\Route;
use OrillaCart\Shared\Security\Capability;
use OrillaCart\Translations\Application\WordLists;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/** A thing's words and their translations in each of the site's other languages, with how many plural forms each language has. */
#[Route('/words/{name}/{id}', methods: ['GET'], capability: Capability::VIEW_SETTINGS, requirements: ['name' => '[a-z][a-z0-9_]*', 'id' => '\d+'])]
final readonly class ShowHeldWordsAction implements RequestHandlerInterface
{
    public function __construct(private WordLists $words, private JsonResponder $responder) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return $this->responder->ok($this->words->show($this->words->holder(PathParameter::string($request, 'name')), PathParameter::id($request)));
    }
}
