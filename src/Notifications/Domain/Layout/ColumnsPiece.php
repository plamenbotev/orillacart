<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Domain\Layout;

use OrillaCart\Notifications\Domain\EmailRuleViolation;

/** Two or three columns of other pieces, which stand one under the other on a phone. */
final readonly class ColumnsPiece implements EmailPiece
{
    public const string TYPE = 'columns';

    /**
     * @param non-empty-list<list<EmailPiece>> $columns
     */
    public function __construct(
        public array $columns,
        public ColumnWidths $widths = ColumnWidths::Equal,
    ) {}

    public static function from(PieceFields $fields): self
    {
        $columns = [];
        foreach ($fields->list('columns', 3) as $pieces) {
            $columns[] = EmailLayout::pieces($pieces, false);
        }
        if (\count($columns) < 2) {
            throw new EmailRuleViolation('Columns are two or three.', 'orillacart_email_columns');
        }
        $widths = $fields->choice('widths', ColumnWidths::class) ?? ColumnWidths::Equal;

        return new self($columns, \count($columns) === 2 ? $widths : ColumnWidths::Equal);
    }

    public function toArray(): array
    {
        return ['type' => self::TYPE, 'columns' => array_map(static fn(array $pieces): array => array_map(static fn(EmailPiece $piece): array => $piece->toArray(), $pieces), $this->columns)]
            + ($this->widths === ColumnWidths::Equal ? [] : ['widths' => $this->widths->value]);
    }

    public function texts(): array
    {
        return array_merge(...array_map(static fn(array $pieces): array => array_merge(...array_map(static fn(EmailPiece $piece): array => $piece->texts(), $pieces)), $this->columns));
    }

    public function withTexts(\Closure $words): self
    {
        return new self(array_map(static fn(array $pieces): array => array_map(static fn(EmailPiece $piece): EmailPiece => $piece->withTexts($words), $pieces), $this->columns), $this->widths);
    }

    public function all(): array
    {
        return [$this, ...array_merge(...$this->columns)];
    }
}
