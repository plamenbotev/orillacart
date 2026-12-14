<?php

declare(strict_types=1);

namespace OrillaCart\Scripting\Application\Dto;

/**
 * What one run is allowed and knows about the extension it runs for: the permissions a manager granted, the
 * hosts it may call, its settings' values, and its id for the log; and the values of its secret settings, which no
 * text a run leaves behind (a log line, an error) shows (PLAN 1006).
 */
final readonly class Grant
{
    /**
     * @param list<string>               $permissions `orders:read`, `http`, …
     * @param list<string>               $hosts       the hosts `http` may call
     * @param array<string, string|bool> $settings    the extension's own settings
     * @param list<string>               $secrets     the values of its secret settings
     */
    public function __construct(
        public string $extension = '',
        public array $permissions = [],
        public array $hosts = [],
        public array $settings = [],
        public array $secrets = [],
    ) {}

    /** The text with every secret it quotes, as written or as in an address, shown as dots. */
    public function hidden(string $text): string
    {
        foreach ($this->secrets as $secret) {
            if ($secret !== '') {
                $text = str_replace([$secret, rawurlencode($secret), substr((string) json_encode($secret, JSON_UNESCAPED_UNICODE), 1, -1)], '•••', $text);
            }
        }

        return $text;
    }

    /** A value with every text in it, keys too, hidden as hidden() does. */
    public function hiddenIn(mixed $value): mixed
    {
        if ($this->secrets === []) {
            return $value;
        }
        if (\is_string($value)) {
            return $this->hidden($value);
        }
        if (!\is_array($value)) {
            return $value;
        }
        $hidden = [];
        foreach ($value as $key => $item) {
            $hidden[\is_string($key) ? $this->hidden($key) : $key] = $this->hiddenIn($item);
        }

        return $hidden;
    }

    public function allows(string $permission): bool
    {
        return \in_array($permission, $this->permissions, true);
    }
}
