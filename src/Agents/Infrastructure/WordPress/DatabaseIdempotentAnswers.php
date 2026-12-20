<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Infrastructure\WordPress;

use OrillaCart\Agents\Application\IdempotentAnswers;
use OrillaCart\Shared\Persistence\ClaimPrefix;
use OrillaCart\Shared\Persistence\KeptClaims;
use OrillaCart\Shared\Security\Secrets;
use Psr\Clock\ClockInterface;

/**
 * Claims and answers by key in rows of the site's options (KeptClaims), each named for its key and holding until
 * when it counts, then, sealed (an answer holds the buyer's details), the body's fingerprint and the answer. Claimed
 * before the change runs and answered after it, each kept on its own: the change runs in transactions of its own. A claim is an
 * insert the database refuses when the row is there, so of two requests sent at once only one runs. Not the object
 * cache: one that evicts, or is not shared by every server, would let a retry run again.
 */
final readonly class DatabaseIdempotentAnswers implements IdempotentAnswers
{
    public function __construct(private Secrets $secrets, private KeptClaims $claims, private ClockInterface $clock) {}

    public function claim(string $key, string $body): ?array
    {
        // What ran out is gone first: an answer after its day, a claim whose request never answered.
        $now = $this->clock->now()->getTimestamp();
        if ($this->claims->claim(ClaimPrefix::AgentKey, $key, $now + self::CLAIM_SECONDS, $now, $this->value($body, null))) {
            return null;
        }

        // Unreadable, or gone in between: as a request still running, which a retry waits for.
        return $this->read($this->claims->value(ClaimPrefix::AgentKey, $key) ?? '') ?? ['body' => $body, 'answer' => null];
    }

    public function keep(string $key, string $body, array $answer): void
    {
        $this->claims->keep(ClaimPrefix::AgentKey, $key, $this->clock->now()->getTimestamp() + DAY_IN_SECONDS, $this->value($body, $answer));
    }

    public function release(string $key): void
    {
        $this->claims->release(ClaimPrefix::AgentKey, $key);
    }

    /** @param array{status: int, body: array<string, mixed>}|null $answer */
    private function value(string $body, ?array $answer): string
    {
        return $this->secrets->seal((string) wp_json_encode(['body' => $body, 'answer' => $answer]));
    }

    /** @return array{body: string, answer: array{status: int, body: array<string, mixed>}|null}|null */
    private function read(string $stored): ?array
    {
        $plain = $this->secrets->open($stored);
        $known = $plain === null ? null : json_decode($plain, true);
        if (!\is_array($known) || !\is_string($known['body'] ?? null)) {
            return null;
        }
        $answer = $known['answer'] ?? null;
        if (!\is_array($answer) || !\is_int($answer['status'] ?? null) || !\is_array($answer['body'] ?? null)) {
            return ['body' => $known['body'], 'answer' => null];
        }
        $named = [];
        foreach ($answer['body'] as $name => $value) {
            $named[(string) $name] = $value;
        }

        return ['body' => $known['body'], 'answer' => ['status' => $answer['status'], 'body' => $named]];
    }
}
