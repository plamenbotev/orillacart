<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Infrastructure\WordPress;

use OrillaCart\Agents\Application\SigningKeyStore;
use OrillaCart\Shared\Lifecycle\LifecycleListener;
use OrillaCart\Shared\Lifecycle\RemovesShopData;
use OrillaCart\Shared\Security\HoldsSealedValues;
use OrillaCart\Shared\Security\Secrets;

/**
 * The shop's signing keys in an option of their own, not autoloaded (read when the profile is, or something is
 * signed), each private key sealed. Uninstalling with the shop's data removes them, and what else the shop kept
 * about selling through agents.
 *
 * @phpstan-import-type KeptKey from SigningKeyStore
 */
final readonly class OptionSigningKeyStore implements SigningKeyStore, HoldsSealedValues, LifecycleListener, RemovesShopData
{
    public const string OPTION = 'orillacart_agent_signing_keys';

    public function __construct(private Secrets $secrets) {}

    public function all(): array
    {
        $keys = [];
        foreach ($this->stored() as $key) {
            $key['private'] = $this->secrets->open($key['private']) ?? '';
            $keys[] = $key;
        }

        return $keys;
    }

    public function begin(array $keys): bool
    {
        return add_option(self::OPTION, $this->sealed($keys), '', false);
    }

    public function replace(array $keys): void
    {
        update_option(self::OPTION, $this->sealed($keys), false);
    }

    public function sealedValues(): array
    {
        return array_values(array_filter(array_column($this->stored(), 'private'), static fn(string $private): bool => $private !== ''));
    }

    public function resealValues(): void
    {
        $this->replace($this->all());
    }

    public function activate(): void {}

    public function upgrade(?string $fromVersion): void {}

    public function deactivate(): void {}

    public function uninstall(): void
    {
        delete_option(self::OPTION);
        delete_option(OptionAgentCommerceSwitch::OPTION);
        delete_option(OptionAgentCommerceSwitch::SIGNATURES);
        delete_option(OptionAgentCommerceSwitch::WHICH_PLATFORMS);
        delete_option(OptionAgentCommerceSwitch::NAMED_PLATFORMS);
    }

    /**
     * @param list<KeptKey> $keys
     *
     * @return list<KeptKey> with each private key sealed
     */
    private function sealed(array $keys): array
    {
        return array_map(function (array $key): array {
            $key['private'] = $this->secrets->seal($key['private']);

            return $key;
        }, $keys);
    }

    /**
     * What the option holds, each entry of the shape a key is kept in and no other.
     *
     * @return list<KeptKey> the private keys as kept: sealed
     */
    private function stored(): array
    {
        $keys = [];
        $stored = get_option(self::OPTION);
        foreach (\is_array($stored) ? $stored : [] as $key) {
            if (!\is_array($key) || !\is_string($key['kid'] ?? null) || !\is_array($key['jwk'] ?? null) || !\is_string($key['private'] ?? null) || !\is_int($key['created'] ?? null)) {
                continue;
            }
            $retired = $key['retired'] ?? null;
            $keys[] = [
                'kid' => $key['kid'],
                'jwk' => array_filter($key['jwk'], static fn(mixed $member, mixed $name): bool => \is_string($member) && \is_string($name), \ARRAY_FILTER_USE_BOTH),
                'private' => $key['private'],
                'created' => $key['created'],
                'retired' => \is_int($retired) ? $retired : null,
            ];
        }

        return $keys;
    }
}
