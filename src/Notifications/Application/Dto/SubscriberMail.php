<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Application\Dto;

/** Only for a current subscriber. The optional job gets ids, never the address or the message. */
final readonly class SubscriberMail
{
    /** @param list<int|null> $arguments */
    private function __construct(public ?string $job, public array $arguments) {}

    /** Checks both the add-on's request and the copy in the sealed email. */
    public static function from(mixed $job, mixed $arguments): self
    {
        if (($job === null && $arguments !== []) || ($job !== null && (!\is_string($job) || preg_match('/\A[a-z0-9_]{1,40}\z/', $job) !== 1))) {
            throw new \InvalidArgumentException('Give the name of the job for an email held back.');
        }
        if (!\is_array($arguments) || \count($arguments) > 16 || !array_is_list($arguments)) {
            throw new \InvalidArgumentException('Give the job up to 16 ids.');
        }

        $ids = [];
        foreach ($arguments as $id) {
            if ($id !== null && !\is_int($id)) {
                throw new \InvalidArgumentException('Each job argument must be an id or null.');
            }
            $ids[] = $id;
        }

        return new self($job, $ids);
    }
}
