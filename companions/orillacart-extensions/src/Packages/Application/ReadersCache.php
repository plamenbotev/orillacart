<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application;

/**
 * The cache as a run that only reads has it (a tool listed as reading, a GET route run as a tool): it reads what the
 * extension keeps, and keeps its own notes apart, where only such runs find them. Nobody was asked before it ran, so
 * what the assistant gave it must not come to a run that sends: a public route, a job, an event.
 */
final readonly class ReadersCache implements ExtensionCache
{
    public function __construct(private ExtensionCache $shared, private ExtensionCache $notes) {}

    public function get(string $extension, string $key): mixed
    {
        return $this->notes->get($extension, $key) ?? $this->shared->get($extension, $key);
    }

    public function put(string $extension, string $key, mixed $value, int $seconds): void
    {
        $this->notes->put($extension, $key, $value, $seconds);
    }

    /** Its own note alone: a value of the others' gone would tell them something too. */
    public function forget(string $extension, string $key): void
    {
        $this->notes->forget($extension, $key);
    }

    public function forgetMentioning(string $extension, string $email): void
    {
        $this->notes->forgetMentioning($extension, $email);
        $this->shared->forgetMentioning($extension, $email);
    }

    public function forgetExtension(string $extension): void
    {
        $this->notes->forgetExtension($extension);
        $this->shared->forgetExtension($extension);
    }

    public function forgetEnded(): void
    {
        $this->notes->forgetEnded();
        $this->shared->forgetEnded();
    }
}
