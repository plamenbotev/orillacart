<?php

declare(strict_types=1);

namespace OrillaCart\Returns\Http;

use OrillaCart\Returns\Application\WithdrawalHandles;
use OrillaCart\Returns\Application\WithdrawalRequests;
use OrillaCart\Shared\Http\HttpException;
use OrillaCart\Shared\Http\Security\Authorization;
use Psr\Http\Message\ServerRequestInterface;

/**
 * The token a request to a withdrawal's action stands for: the one it sent, the one in the cookie the withdrawal
 * page's handle points to (WithdrawalHandles), or a new one for the order's logged-in customer.
 */
final readonly class PresentedWithdrawal
{
    public function __construct(
        private WithdrawalRequests $withdrawals,
        private Authorization $authorization,
    ) {}

    /**
     * @throws HttpException 410 when the page's handle has no token behind it any more
     */
    public function of(ServerRequestInterface $request, #[\SensitiveParameter] string $presented): string
    {
        $kept = $request->getCookieParams()[WithdrawalHandles::COOKIE] ?? null;

        $customerId = $this->authorization->userId();
        $own = WithdrawalHandles::order($presented);

        return WithdrawalHandles::token($presented, \is_string($kept) ? $kept : null)
            ?? ($customerId === null || $own === null ? null : $this->withdrawals->tokenFor($customerId, $own))
            ?? throw new HttpException(410, 'orillacart_withdrawal_not_kept', 'This page was open for too long. Open the link in your email again, or log in and open the order again.');
    }
}
