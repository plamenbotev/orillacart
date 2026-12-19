<?php

declare(strict_types=1);

namespace OrillaCart\Assistant\Application\Dto;

/**
 * A call put up for the owner's answer on the approval page: which call, and what the page tells the owner of it.
 */
final readonly class ApprovalRequest
{
    /**
     * @param string $call     the call's digest: the same call, made again, finds its approval by it
     * @param string $title    the tool's title, as the page names it
     * @param string $risk     what could go wrong, in words
     * @param string $what     what the call would do, in words
     * @param string $tool     the tool, by name
     * @param int    $allowFor for how many minutes the owner may let the key run the tool unasked with their yes: 0
     *                         when the yes is for this call only
     */
    public function __construct(
        public string $call,
        public string $title,
        public string $risk,
        public string $what,
        public string $tool = '',
        public int $allowFor = 0,
    ) {}
}
