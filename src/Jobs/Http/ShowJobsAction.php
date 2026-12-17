<?php

declare(strict_types=1);

namespace OrillaCart\Jobs\Http;

use OrillaCart\Jobs\Application\JobOverview;
use OrillaCart\Shared\Http\Output\JsonResponder;
use OrillaCart\Shared\Http\Routing\Route;
use OrillaCart\Shared\Security\Capability;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * What background jobs wait and run, by lane and type, the workers, what failed, and what the jobs did lately; nothing
 * changes.
 */
#[Route('/jobs', methods: ['GET'], capability: Capability::VIEW_SETTINGS)]
final readonly class ShowJobsAction implements RequestHandlerInterface
{
    public function __construct(
        private JobOverview $jobs,
        private JsonResponder $responder,
    ) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return $this->responder->ok($this->jobs->overview());
    }
}
