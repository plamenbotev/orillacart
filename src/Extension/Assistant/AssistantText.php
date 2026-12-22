<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Assistant;

/**
 * A text of the add-on's that the shop's AI assistant can read (an MCP resource), such as a guide to its tools. Every
 * assistant of the shop's may read it, whatever its key allows: put nothing of a customer's in it. Since version 42.
 *
 *     $registry->assistantText(new AssistantText('bookings://guide', 'bookings_guide', 'How bookings work', 'Read before using the bookings_ tools.', fn(): string => …));
 */
final readonly class AssistantText
{
    /**
     * @param string $uri         its address, unique in the shop: the add-on's name, "://" and a path
     * @param string $name        lowercase letters, digits and underscores, up to 40, unique in the shop
     * @param string $description when to read it, for the model
     * @param \Closure(): string $text asked for each time it is read
     * @param string $type        text/markdown, text/plain or application/json
     */
    public function __construct(
        public string $uri,
        public string $name,
        public string $title,
        public string $description,
        public \Closure $text,
        public string $type = 'text/markdown',
    ) {}
}
