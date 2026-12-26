<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Infrastructure\Database;

use OrillaCartExtensions\Packages\Application\ExtensionCache;
use OrillaCartExtensions\Scripting\Application\Host\HostRules;

final readonly class DatabaseExtensionCache implements ExtensionCache
{
    /** @param string $area KeptValues::CACHE, or NOTES for what runs that only read keep */
    public function __construct(private KeptValues $kept, private string $area = KeptValues::CACHE) {}

    public function get(string $extension, string $key): mixed
    {
        $value = $this->kept->get($extension, $this->area, $key);

        return $value === null ? null : json_decode($value, true, 512, \JSON_THROW_ON_ERROR);
    }

    public function put(string $extension, string $key, mixed $value, int $seconds): void
    {
        $this->kept->put($extension, $this->area, $key, json_encode($value, \JSON_THROW_ON_ERROR | \JSON_PRESERVE_ZERO_FRACTION), $seconds, HostRules::CACHE_KEYS, HostRules::CACHE_TOTAL_BYTES);
    }

    public function forget(string $extension, string $key): void
    {
        $this->kept->forget($extension, $this->area, $key);
    }

    public function forgetMentioning(string $extension, string $email): void
    {
        $this->kept->forgetMentioning($extension, $email);
    }

    public function forgetExtension(string $extension): void
    {
        $this->kept->forgetExtension($extension);
    }

    public function forgetEnded(): void
    {
        $this->kept->forgetEnded();
    }
}
