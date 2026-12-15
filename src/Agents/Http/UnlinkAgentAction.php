<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Http;

use OrillaCart\Agents\Application\AgentLinks;
use OrillaCart\Shared\Http\HttpException;
use OrillaCart\Shared\Http\Input\PathParameter;
use OrillaCart\Shared\Http\Output\JsonResponder;
use OrillaCart\Shared\Http\Routing\Route;
use OrillaCart\Shared\Http\Security\Authorization;
use OrillaCart\Shared\Security\Capability;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/** A customer unlinks an assistant from their own account (design 76): its tokens stop working at once. */
#[Route('/account/assistants/{id}', methods: ['DELETE'], capability: Capability::ACCOUNT, requirements: ['id' => '[1-9][0-9]{0,9}'])]
final readonly class UnlinkAgentAction implements RequestHandlerInterface
{
    public function __construct(
        private AgentLinks $links,
        private Authorization $authorization,
        private JsonResponder $responder,
    ) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $customerId = $this->authorization->userId() ?? throw HttpException::unauthorized();
        if (!$this->links->unlink($customerId, (int) PathParameter::string($request, 'id'))) {
            throw HttpException::notFound();
        }

        return $this->responder->ok(['assistants' => $this->links->ofCustomer($customerId)]);
    }
}
