<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Domain;

use Doctrine\ORM\Mapping as ORM;
use OrillaCart\Notifications\Domain\Layout\EmailLayout;

/** An email the shop wrote itself, in place of the plugin's of the name (design 90). */
#[ORM\Entity]
#[ORM\Table(name: 'edited_emails')]
class EditedEmail
{
    public const int MAX_NAME_LENGTH = 60;

    /** Counted up by every save: a save of a copy changed meanwhile by someone else is refused (design 79). */
    #[ORM\Version]
    #[ORM\Column(type: 'integer', options: ['default' => 1])]
    private int $version = 1;

    #[ORM\Column(type: 'text')]
    private string $subject = '';

    /** @var list<array<string, mixed>> as EmailLayout::toArray() writes them */
    #[ORM\Column(type: 'json')]
    private array $pieces = [];

    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;

    #[ORM\Column(nullable: true)]
    private ?int $updatedBy;

    public function __construct(
        /** As EmailMessages names it: "order-shipped". */
        #[ORM\Id]
        #[ORM\Column(length: self::MAX_NAME_LENGTH)]
        private string $name,
        EmailLayout $layout,
        \DateTimeImmutable $at,
        ?int $by,
    ) {
        $this->updatedAt = $at;
        $this->updatedBy = $by;
        $this->change($layout, $at, $by);
    }

    public function name(): string
    {
        return $this->name;
    }

    /** @throws EmailRuleViolation for pieces kept before that no email can have now */
    public function layout(): EmailLayout
    {
        return EmailLayout::from($this->subject, $this->pieces);
    }

    public function updatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function change(EmailLayout $layout, \DateTimeImmutable $at, ?int $by): void
    {
        $this->subject = $layout->subject;
        $this->pieces = $layout->toArray();
        $this->updatedAt = $at;
        $this->updatedBy = $by;
    }
}
