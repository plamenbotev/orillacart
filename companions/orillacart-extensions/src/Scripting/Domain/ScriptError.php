<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Domain;

/** An error a value or the host raised in a script's run: its message is the script's to read, and a log's. */
final class ScriptError extends \RuntimeException implements Catchable
{
    /** How much of a quoted input a message shows, and from how long a quote on it is cut. */
    private const int QUOTED = 60;
    private const int QUOTED_CUT_FROM = 100;
    /** A message as long as this is the code's sentence and left whole: its own quotes ("sort") are not input. */
    private const int A_SENTENCE = 400;
    /** The longest a message is: the code writes a sentence; anything past this is input it quoted. */
    private const int LONGEST = 1000;

    public function __construct(string $message = '', int $code = 0, ?\Throwable $previous = null)
    {
        parent::__construct(self::excerpted($message), $code, $previous);
    }

    public function value(): array
    {
        return ['kind' => 'error', 'message' => $this->getMessage(), 'data' => null];
    }

    /**
     * The message as a person reads it (PLAN 1175). It names what the script gave, which may be bytes that are no
     * text (it is read as JSON and in a log), and may be as long as a script's value: a megabyte given as a shipping
     * code came back whole in the refusal, into the run's log, the debugger and the error the caller is sent. A quote
     * of the input ("…") longer than a line shows its start and how long it was; whatever else is too long is cut.
     */
    private static function excerpted(string $message): string
    {
        $message = mb_scrub($message, 'UTF-8');
        if (mb_strlen($message) <= self::A_SENTENCE) {
            return $message;
        }
        $message = preg_replace_callback(
            '/"([^"]{' . self::QUOTED_CUT_FROM . ',}+)"/u',
            static fn(array $quote): string => '"' . mb_substr($quote[1], 0, self::QUOTED) . '…" (' . mb_strlen($quote[1]) . ' characters)',
            $message,
        ) ?? $message;

        return mb_strlen($message) > self::LONGEST ? mb_substr($message, 0, self::LONGEST) . '…' : $message;
    }
}
