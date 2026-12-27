<?php

declare(strict_types=1);

namespace OrillaCart\Returns\Http;

use OrillaCart\Returns\Application\Dto\AnswerWithdrawal;
use OrillaCart\Returns\Application\WithdrawalRequests;
use OrillaCart\Shared\Http\Input\RequestMapper;
use OrillaCart\Shared\Http\Output\JsonResponder;
use OrillaCart\Shared\Http\Routing\Route;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Whether a withdrawal declared by the order's number and email is the customer's, from the link in its
 * acknowledgement. Nothing is refunded, refused or cancelled by the answer: the shop reads it.
 */
#[Route('/withdrawals/answers', methods: ['POST'], capability: Route::PUBLIC, guard: 'withdrawals')]
final readonly class AnswerWithdrawalAction implements RequestHandlerInterface
{
    public function __construct(
        private WithdrawalRequests $withdrawals,
        private PresentedWithdrawal $presented,
        private RequestMapper $input,
        private JsonResponder $responder,
    ) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $command = $this->input->body($request, AnswerWithdrawal::class);
        $this->withdrawals->answer(new AnswerWithdrawal($this->presented->of($request, $command->token), $command->mine));

        return $this->responder->ok(['mine' => $command->mine]);
    }
}
