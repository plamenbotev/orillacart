<?php

declare(strict_types=1);

namespace OrillaCart\Setup\Http;

use OrillaCart\Setup\Application\SetupService;
use OrillaCart\Shared\Http\Input\PathParameter;
use OrillaCart\Shared\Http\Input\RequestMapper;
use OrillaCart\Shared\Http\Output\JsonResponder;
use OrillaCart\Shared\Http\Routing\Route;
use OrillaCart\Shared\Http\Routing\Tool;
use OrillaCart\Shared\Security\Capability;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/** Keeps one step's answers, as its questions ask for them; nothing in the shop changes until the plan is applied. */
#[Tool(leftOut: 'Each step takes its own answers: the assistant has a tool per step, setup_answer_<step>, with that step\'s questions.')]
#[Route('/setup/answers/{step}', methods: ['PUT'], capability: Capability::SETTINGS, requirements: ['step' => '[a-z][a-z_]{0,39}'], keys: true)]
final readonly class SaveSetupAnswersAction implements RequestHandlerInterface
{
    public function __construct(
        private SetupService $setup,
        private JsonResponder $responder,
    ) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return $this->responder->ok($this->setup->answer(PathParameter::string($request, 'step'), RequestMapper::fields($request)));
    }
}
