<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Application\Dto;

use OrillaCartExtensions\Scripting\Application\RunSecrets;
use OrillaCartExtensions\Scripting\Application\SecretText;

/**
 * What one run is allowed and knows about the extension it runs for: the permissions a manager granted, the
 * hosts it may call, its settings' values, and its id for the log; and the values of its secret settings, which no
 * text a run leaves behind (a log line, an error) shows (PLAN 1006).
 */
final readonly class Grant
{
    /** Before a host the extension shows pages, pictures and films of and links to: `embed:maps.example`. */
    private const string EMBED = 'embed:';

    /** Before one of those whose pages may send forms and open windows: `embed_forms:booking.example`. */
    private const string EMBED_FORMS = 'embed_forms:';

    /** The name its records, and its fields on the shop's, are kept under: its own, or a test's, which starts empty. */
    public string $keeps;

    /** What the run hides: the secret settings it started with and those it learned since. */
    public RunSecrets $secrets;

    /**
     * @param list<string>               $permissions `orders:read`, `http`, …
     * @param list<string>               $hosts       the hosts `http` may call
     * @param array<string, string|bool> $settings    the extension's own settings
     * @param list<string>               $secrets     the values of its secret settings
     * @param list<string>               $secretKeys  the settings its files declare secret: a value settings.set
     *                                                saves under one is hidden from then on
     * @param string|null                $keeps       the name its records are kept under, when not its own
     */
    public function __construct(
        public string $extension = '',
        public array $permissions = [],
        public array $hosts = [],
        public array $settings = [],
        array $secrets = [],
        public array $secretKeys = [],
        ?string $keeps = null,
    ) {
        $this->keeps = $keeps ?? $extension;
        $this->secrets = new RunSecrets($secrets);
    }

    /** Whether a value kept under the setting's name is a secret: declared one, or named as one. */
    public function namesASecret(string $key): bool
    {
        return \in_array($key, $this->secretKeys, true) || \OrillaCartExtensions\Scripting\Application\Recorder::namesASecret($key);
    }

    /** The text with every secret it holds, written out or encoded, shown as dots (SecretText). */
    public function hidden(string $text): string
    {
        return SecretText::hidden($text, $this->secrets->all());
    }

    /** Plain data (Ops::plain()) with every text in it, keys too, hidden as hidden() does, and a secret read as a number. */
    public function hiddenIn(mixed $value): mixed
    {
        if ($this->secrets->all() === []) {
            return $value;
        }
        if (\is_string($value)) {
            return $this->hidden($value);
        }
        if (\is_int($value) || \is_float($value)) {
            return \in_array((string) $value, $this->secrets->all(), true) ? SecretText::DOTS : $value;
        }
        if ($value instanceof \ArrayObject) {
            return new \ArrayObject((array) $this->hiddenIn($value->getArrayCopy()));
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

    /**
     * The other sites a list of permissions names for showing and linking to.
     *
     * @param list<string> $permissions
     *
     * @return list<string> hosts, in lower case
     */
    public static function embedsIn(array $permissions): array
    {
        return self::hostsIn(self::EMBED, $permissions);
    }

    /**
     * Those of them whose pages may also send forms and open windows, as a sign-in or a booking does.
     *
     * @param list<string> $permissions
     *
     * @return list<string> hosts, in lower case
     */
    public static function embedFormsIn(array $permissions): array
    {
        return self::hostsIn(self::EMBED_FORMS, $permissions);
    }

    /**
     * @param list<string> $permissions
     *
     * @return list<string>
     */
    private static function hostsIn(string $area, array $permissions): array
    {
        $hosts = [];
        foreach ($permissions as $permission) {
            if (str_starts_with($permission, $area)) {
                $hosts[] = strtolower(substr($permission, \strlen($area)));
            }
        }

        return $hosts;
    }

    /**
     * Whether the address goes over https to one of the hosts.
     *
     * @param list<string> $hosts
     */
    public static function leadsTo(string $url, array $hosts): bool
    {
        $host = parse_url($url, \PHP_URL_HOST);

        return preg_match('/[\x00-\x20\x7f\\\\]/', $url) !== 1 && preg_match('#^https://#i', $url) === 1 && \is_string($host) && \in_array(strtolower($host), array_map(strtolower(...), $hosts), true);
    }

    /** Whether it is a test's or a preview's run, which reaches nothing the shop has. */
    public function inATest(): bool
    {
        return $this->keeps !== $this->extension;
    }

    public function allows(string $permission): bool
    {
        return \in_array($permission, $this->permissions, true);
    }
}
