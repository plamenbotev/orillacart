<?php

declare(strict_types=1);

namespace OrillaCart\Shared\Http\Signatures;

/**
 * One signature a message carries, as its Signature-Input and Signature fields state it: not yet verified.
 */
final readonly class ClaimedSignature
{
    /**
     * @param list<string>              $components what it says it covers, in its order: derived ones ("@method")
     *                                              and field names, lower-case; one member of a field as `signature-agent;key="sig1"`
     * @param array<string, int|string> $parameters created, expires, keyid, alg, nonce, tag
     * @param string                    $stated     the components and parameters, written as the signer signed them
     * @param string                    $signature  the bytes
     */
    public function __construct(
        public string $label,
        public array $components,
        public array $parameters,
        public string $stated,
        #[\SensitiveParameter]
        public string $signature,
    ) {}

    public function keyId(): ?string
    {
        $id = $this->parameters['keyid'] ?? null;

        return \is_string($id) && $id !== '' ? $id : null;
    }

    public function created(): ?int
    {
        $at = $this->parameters['created'] ?? null;

        return \is_int($at) ? $at : null;
    }

    public function expires(): ?int
    {
        $at = $this->parameters['expires'] ?? null;

        return \is_int($at) ? $at : null;
    }

    public function covers(string $component): bool
    {
        return \in_array($component, $this->components, true);
    }
}
