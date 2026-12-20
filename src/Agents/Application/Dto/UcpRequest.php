<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Application\Dto;

use OrillaCart\Shared\Http\Signatures\SignedMessage;

/**
 * One operation an agent asks for, over REST or MCP, with all that came with it.
 */
final readonly class UcpRequest
{
    /**
     * @param string        $operation the operation, as UCP names it: create_checkout, search_catalog…
     * @param array<mixed>  $arguments the operation's input: a checkout, a search, an id
     * @param string        $agent     the agent's profile URL
     * @param string|null   $key       the idempotency key, for a change
     * @param string        $body      what the request carried, as sent: a key reused with another is a conflict
     * @param SignedMessage $message   the request as it came, for the signatures it may carry
     * @param string|null   $bearer    the buyer's link (design 76), when the request carries one
     * @param string        $languages the request's Accept-Language: the languages the buyer reads, unless the
     *                                 operation's context names one (PLAN 1017)
     */
    public function __construct(
        public string $operation,
        public array $arguments,
        public string $agent,
        public ?string $key,
        public string $body,
        public SignedMessage $message,
        #[\SensitiveParameter]
        public ?string $bearer = null,
        public string $languages = '',
    ) {}
}
