<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Domain;

use Doctrine\ORM\Mapping as ORM;

/**
 * What a platform's agents did here on one day, counted (PLAN 695): checkout sessions started, handed to the buyer
 * (the buyer opened the agent's link and took the cart) and completed (the buyer placed the order). Sessions that
 * became no order are forgotten a day after they end, so the counts are kept apart from them. No buyer is in it.
 */
#[ORM\Entity(readOnly: true)]
#[ORM\Table(name: 'agent_activity')]
class AgentActivityDay
{
    public const string STARTED = 'started';
    public const string HANDED = 'handed';
    public const string COMPLETED = 'completed';

    public function __construct(
        #[ORM\Id]
        #[ORM\Column(type: 'date_immutable')]
        public readonly \DateTimeImmutable $day,
        /** The host of the agent's profile, as an order's source names it. */
        #[ORM\Id]
        #[ORM\Column(length: 100)]
        public readonly string $platform,
        #[ORM\Column(options: ['default' => 0])]
        public readonly int $started = 0,
        #[ORM\Column(options: ['default' => 0])]
        public readonly int $handed = 0,
        #[ORM\Column(options: ['default' => 0])]
        public readonly int $completed = 0,
    ) {}
}
