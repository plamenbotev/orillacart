<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Platform;

use OrillaCart\Extension\Log;
use Psr\Log\AbstractLogger;
use Psr\Log\LogLevel;

/** The shop's log, as this plugin's classes write to it. */
final class ShopLogger extends AbstractLogger
{
    public function __construct(private readonly Log $log) {}

    /** @param array<array-key, mixed> $context */
    public function log(mixed $level, string|\Stringable $message, array $context = []): void
    {
        $told = [];
        foreach ($context as $name => $value) {
            $told[(string) $name] = match (true) {
                $value instanceof \Throwable => \sprintf('%s at %s:%d', $value::class, $value->getFile(), $value->getLine()),
                \is_scalar($value), $value === null => $value,
                $value instanceof \Stringable => (string) $value,
                default => get_debug_type($value),
            };
        }
        match ($level) {
            LogLevel::DEBUG, LogLevel::INFO, LogLevel::NOTICE => $this->log->info((string) $message, $told),
            LogLevel::WARNING => $this->log->warning((string) $message, $told),
            default => $this->log->error((string) $message, $told),
        };
    }
}
