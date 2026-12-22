<?php

declare(strict_types=1);

namespace OrillaCart\Translations\Http;

use OrillaCart\Shared\Http\Input\PathParameter;
use OrillaCart\Shared\Http\Input\RequestMapper;
use OrillaCart\Shared\Http\Output\JsonResponder;
use OrillaCart\Shared\Http\Routing\Route;
use OrillaCart\Shared\Http\Routing\Tool;
use OrillaCart\Shared\Security\Capability;
use OrillaCart\Translations\Application\Dto\SaveHeldWords;
use OrillaCart\Translations\Application\WordLists;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/** Saves translations of a thing's words, by the word's key and the locale; the words and languages not sent keep theirs, an empty text removes one. Answers the words and translations as they are now. */
#[Tool(risk: Tool::PUBLISHING)]
#[Route('/words/{name}/{id}', methods: ['PUT'], capability: Capability::SETTINGS, requirements: ['name' => '[a-z][a-z0-9_]*', 'id' => '\d+'])]
final readonly class SaveHeldWordsAction implements RequestHandlerInterface
{
    public function __construct(private WordLists $words, private RequestMapper $input, private JsonResponder $responder) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $holder = $this->words->holder(PathParameter::string($request, 'name'));
        $id = PathParameter::id($request);
        $this->words->save($holder, $id, $this->input->body($request, SaveHeldWords::class)->translations);

        return $this->responder->ok($this->words->show($holder, $id));
    }
}
