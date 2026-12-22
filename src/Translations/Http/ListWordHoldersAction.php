<?php

declare(strict_types=1);

namespace OrillaCart\Translations\Http;

use OrillaCart\Shared\Http\Output\JsonResponder;
use OrillaCart\Shared\Http\Routing\Route;
use OrillaCart\Shared\Security\Capability;
use OrillaCart\Translations\Application\WordLists;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/** The kinds of things of add-ons' own whose words are translated in the shop, such as a bookings plugin's services; those with a screen of their own for it are not among them. */
#[Route('/words', methods: ['GET'], capability: Capability::VIEW_SETTINGS)]
final readonly class ListWordHoldersAction implements RequestHandlerInterface
{
    public function __construct(private WordLists $words, private JsonResponder $responder) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return $this->responder->ok($this->words->holders());
    }
}
