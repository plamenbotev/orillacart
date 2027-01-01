<?php

declare(strict_types=1);

namespace OrillaCart\Jobs\Domain;

use Doctrine\ORM\Mapping as ORM;

/**
 * A job that used up its attempts, or that its handler gave up on: kept with its payload and error until the
 * shop retries or deletes it.
 */
#[ORM\Entity(readOnly: true)]
#[ORM\Table(name: 'failed_jobs')]
#[ORM\Index(name: 'failed_job_when', columns: ['failed_at'])]
#[ORM\Index(name: 'failed_job_type', columns: ['type'])]
class FailedJob
{
    /** The job's own: one failure is kept of each work, and a retry puts it back under it. */
    #[ORM\Id]
    #[ORM\Column(type: 'binary', length: 32, options: ['fixed' => true])]
    private string $id;

    public function __construct(
        #[ORM\Column(length: 40)]
        private string $queue,
        #[ORM\Column(length: Job::MAX_TYPE_LENGTH)]
        private string $type,
        #[ORM\Column(type: 'binary', length: Job::MAX_KEY_LENGTH, nullable: true)]
        private ?string $uniqueKey,
        #[ORM\Column(type: 'text')]
        private string $payload,
        #[ORM\Column(type: 'text')]
        private string $error,
        #[ORM\Column]
        private int $attempts,
        #[ORM\Column]
        private \DateTimeImmutable $failedAt,
    ) {
        $this->id = JobKey::id($type, $uniqueKey);
    }

    public function id(): string
    {
        return $this->id;
    }

    public function type(): string
    {
        return $this->type;
    }
}
