<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Security;

use OrillaCart\Shared\Domain\Contract;
use OrillaCart\Shared\Persistence\Transactions;
use OrillaCart\Shared\WordPress\AsHook;

/**
 * Nothing leaves the shop while one of its transactions is open (design 79, PLAN 1073): a request out (a payment
 * provider, a courier, a VAT register, a webhook, an extension's call) made inside one is a broken contract. Its
 * answer would be recorded with data a rollback takes back, what it set going outside is not taken back with it, and
 * the transaction's locks wait as long as the other server takes. Ask before the transaction that records the
 * answer, or after it.
 *
 * Every request WordPress sends passes here (pre_http_request), the shop's own through OutboundRequests and those
 * of its payment and search clients alike. First of the filters, so a request a test or another plugin answers
 * itself is held to the rule too. The contract throws in the tests and with WP_DEBUG; on a live shop it is logged
 * and the request goes.
 */
#[AsHook('pre_http_request', method: 'check', filter: true, priority: \PHP_INT_MIN, arguments: 3)]
final readonly class RequestsOutsideTransactions
{
    public function __construct(private Transactions $transactions) {}

    public function check(mixed $pre, mixed $args, mixed $url): mixed
    {
        Contract::holds(!$this->transactions->isOpen(), \sprintf('A request to %s was sent inside a transaction: ask before the transaction that records the answer, or after it.', \is_string($url) ? (string) parse_url($url, \PHP_URL_HOST) : 'another server'));

        return $pre;
    }
}
