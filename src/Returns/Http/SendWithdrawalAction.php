<?php

declare(strict_types=1);

namespace OrillaCart\Returns\Http;

use OrillaCart\Returns\Application\Dto\SendWithdrawal;
use OrillaCart\Returns\Application\WithdrawalRequests;
use OrillaCart\Shared\Domain\EmailAddress;
use OrillaCart\Shared\Http\Input\RequestMapper;
use OrillaCart\Shared\Http\Output\JsonResponder;
use OrillaCart\Shared\Http\Routing\Route;
use OrillaCart\Shared\Http\Security\RateLimiter;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * "Confirm withdrawal" without an account or a link: the consumer's declaration, by the order's number and email. The
 * answer is the same whether or not an order has them; the email that confirms the declaration says which.
 */
#[Route('/withdrawals/declarations', methods: ['POST'], capability: Route::PUBLIC, guard: 'withdrawals')]
final readonly class SendWithdrawalAction implements RequestHandlerInterface
{
    public const string LIMIT = 'withdrawal_emails';

    public function __construct(
        private WithdrawalRequests $withdrawals,
        private RequestMapper $input,
        private JsonResponder $responder,
        private RateLimiter $limits,
    ) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $command = $this->input->body($request, SendWithdrawal::class);
        // So many emails an address gets a day, from everyone together. The declaration itself is always taken:
        // else anyone could use up a consumer's tries and keep them from withdrawing.
        $mayMail = $this->limits->hit(self::LIMIT, 'email:' . hash('sha256', EmailAddress::key($command->email))) === null;

        return $this->responder->ok($this->withdrawals->declare($command, $mayMail), 202);
    }
}
