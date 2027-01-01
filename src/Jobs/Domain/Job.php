<?php

declare(strict_types=1);

namespace OrillaCart\Jobs\Domain;

use Doctrine\ORM\Mapping as ORM;

/**
 * Work for later, in a lane (queue) that workers serve: build a product's search document, send an order's
 * email. A job with a unique key is the only pending one of its type and key, as its id is made of them: pushing it again counts up its
 * version, so a burst of changes is done once, and a change made while a worker runs it is done again. Workers
 * claim jobs with FOR UPDATE SKIP LOCKED; the SQL lives in the infrastructure, this mapping makes the table.
 */
#[ORM\Entity(readOnly: true)]
#[ORM\Table(name: 'jobs')]
#[ORM\Index(name: 'job_due', columns: ['queue', 'available_at', 'place'])]
#[ORM\Index(name: 'job_available', columns: ['available_at', 'place'])]
#[ORM\Index(name: 'job_type_waiting', columns: ['type', 'available_at', 'locked_until'])]
class Job
{
    public const int MAX_TYPE_LENGTH = 80;
    /** In bytes, which is how its column compares it (JobKey). */
    public const int MAX_KEY_LENGTH = 150;

    /** Of the type and the key (JobKey::id()), or one of its own without a key. */
    #[ORM\Id]
    #[ORM\Column(type: 'binary', length: 32, options: ['fixed' => true])]
    private string $id;

    /** Its place among those due at the same time: the one pushed first goes first. */
    #[ORM\Column(type: 'bigint', options: ['unsigned' => true])]
    private int $place = 0;

    /** Starts at a random number (JobTables::NEW_VERSION), and counts up with each push. */
    #[ORM\Column(type: 'bigint')]
    private int $version = 1;

    #[ORM\Column]
    private int $attempts = 0;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $lockedUntil = null;

    /** The claim that has it: its worker's name and a word of its own, as workers of two servers can have one name. */
    #[ORM\Column(length: 100, nullable: true)]
    private ?string $lockedBy = null;

    /** The version that claim took: another one now means the job was pushed since. */
    #[ORM\Column(type: 'bigint', nullable: true)]
    private ?int $claimedVersion = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $lastError = null;

    public function __construct(
        #[ORM\Column(length: 40)]
        private string $queue,
        #[ORM\Column(length: self::MAX_TYPE_LENGTH)]
        private string $type,
        #[ORM\Column(type: 'binary', length: self::MAX_KEY_LENGTH, nullable: true)]
        private ?string $uniqueKey,
        #[ORM\Column(type: 'text')]
        private string $payload,
        #[ORM\Column]
        private \DateTimeImmutable $availableAt,
        #[ORM\Column]
        private \DateTimeImmutable $createdAt,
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
