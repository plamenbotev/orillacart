<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Infrastructure\WordPress;

use OrillaCart\Agents\Application\IdempotentAnswers;
use OrillaCart\Shared\Security\Secrets;

/**
 * Claims and answers by key in rows of the site's options, each named for its key and holding until when it
 * counts, then, sealed (an answer holds the buyer's details), the body's fingerprint and the answer. A claim is an
 * insert the database refuses when the row is there, so of two requests sent at once only one runs. Not the object
 * cache: one that evicts, or is not shared by every server, would let a retry run again.
 */
final readonly class DatabaseIdempotentAnswers implements IdempotentAnswers
{
    private const string PREFIX = '_orillacart_ucp_key_';

    public function __construct(private Secrets $secrets) {}

    public function claim(string $key, string $body): ?array
    {
        global $wpdb;
        \assert($wpdb instanceof \wpdb);
        // What ran out is gone first: an answer after its day, a claim whose request never answered.
        $wpdb->query((string) $wpdb->prepare(
            "DELETE FROM %i WHERE option_name LIKE %s AND CAST(SUBSTRING_INDEX(option_value, ':', 1) AS UNSIGNED) < %d",
            $wpdb->options,
            $wpdb->esc_like(self::PREFIX) . '%',
            time(),
        ));
        $inserted = $wpdb->query((string) $wpdb->prepare(
            "INSERT IGNORE INTO %i (option_name, option_value, autoload) VALUES (%s, %s, 'off')",
            $wpdb->options,
            self::name($key),
            $this->value(time() + self::CLAIM_SECONDS, $body, null),
        ));
        if ($inserted === 1) {
            return null;
        }
        $stored = $wpdb->get_var((string) $wpdb->prepare('SELECT option_value FROM %i WHERE option_name = %s', $wpdb->options, self::name($key)));

        // Unreadable, or gone in between: as a request still running, which a retry waits for.
        return $this->read(\is_string($stored) ? $stored : '') ?? ['body' => $body, 'answer' => null];
    }

    public function keep(string $key, string $body, array $answer): void
    {
        global $wpdb;
        \assert($wpdb instanceof \wpdb);
        $wpdb->query((string) $wpdb->prepare(
            'UPDATE %i SET option_value = %s WHERE option_name = %s',
            $wpdb->options,
            $this->value(time() + DAY_IN_SECONDS, $body, $answer),
            self::name($key),
        ));
    }

    public function release(string $key): void
    {
        global $wpdb;
        \assert($wpdb instanceof \wpdb);
        $wpdb->query((string) $wpdb->prepare('DELETE FROM %i WHERE option_name = %s', $wpdb->options, self::name($key)));
    }

    /** @param array{status: int, body: array<string, mixed>}|null $answer */
    private function value(int $until, string $body, ?array $answer): string
    {
        return $until . ':' . $this->secrets->seal((string) wp_json_encode(['body' => $body, 'answer' => $answer]));
    }

    /** @return array{body: string, answer: array{status: int, body: array<string, mixed>}|null}|null */
    private function read(string $stored): ?array
    {
        $at = strpos($stored, ':');
        $plain = $at === false ? null : $this->secrets->open(substr($stored, $at + 1));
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

    private static function name(string $key): string
    {
        return self::PREFIX . hash('sha256', $key);
    }
}
