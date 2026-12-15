<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Application;

use OrillaCart\Shared\Http\Signatures\ClaimedSignature;
use OrillaCart\Shared\Http\Signatures\MessageSignatures;
use OrillaCart\Shared\Http\Signatures\PublicJwk;
use OrillaCart\Shared\Http\Signatures\SignedMessage;
use Psr\Clock\ClockInterface;

/**
 * Checks what an agent signed (PLAN 673; UCP's HTTP message signatures, RFC 9421): a request that carries
 * signatures is the agent's only when one of them holds, made with a key the agent's profile publishes and
 * covering the whole request. The shop then knows which platform sent it, and that nobody changed it on the way.
 *
 * A signature counts when it covers what UCP asks: the method, the host and the path; the query when there is
 * one; the body's digest and type when there is a body; and UCP-Agent, Signature-Agent and Idempotency-Key when
 * the request has them. One that covers less is passed over, as is one with a `tag` (another profile of
 * signatures than UCP's own) or an `alg` (UCP takes the algorithm from the key). The body is checked against its
 * Content-Digest (SHA-256). One good signature is enough; when none is, the request is refused.
 *
 * A request without signatures is taken as before unless the owner asks for signatures from every agent.
 */
final readonly class AgentSignatures
{
    public function __construct(
        private PlatformProfiles $profiles,
        private AgentCommerceSwitch $switch,
        private ClockInterface $clock,
    ) {}

    /**
     * @param string $agent the profile the request names, whose keys sign it
     * @param bool   $must  whether what is asked for is given to a signed request only, whatever the owner chose
     *
     * @throws UcpError 401 signature_missing, signature_invalid, key_not_found; 400 digest_mismatch,
     *                  algorithm_unsupported; and what reading the profile throws
     */
    public function check(SignedMessage $message, string $agent, bool $must = false): void
    {
        $input = $message->headers['signature-input'] ?? '';
        $signature = $message->headers['signature'] ?? '';
        if ($input === '' && $signature === '') {
            if ($must) {
                throw new UcpError(401, 'signature_missing', 'This is answered to a signed request only: sign it with a key your profile publishes (Signature-Input, Signature).');
            }
            if ($this->switch->signaturesRequired()) {
                throw new UcpError(401, 'signature_missing', 'This shop takes signed requests only: sign it with a key your profile publishes (Signature-Input, Signature).');
            }

            return;
        }
        if ($message->body !== '' || isset($message->headers['content-digest'])) {
            if (MessageSignatures::bodyIsDigested($message, ['sha-256']) !== true) {
                throw new UcpError(400, 'digest_mismatch', 'The Content-Digest (sha-256) is not the digest of the body sent.');
            }
        }
        $needed = self::needed($message);
        $now = $this->clock->now()->getTimestamp();
        $refusals = [];
        foreach (MessageSignatures::claimed($input, $signature) as $claimed) {
            $keyId = $claimed->keyId();
            if ($keyId === null || isset($claimed->parameters['tag']) || isset($claimed->parameters['alg']) || array_diff($needed, $claimed->components) !== []) {
                continue;
            }
            if ($claimed->expires() !== null && $claimed->expires() <= $now) {
                $refusals['signature_invalid'] = 'The signature ' . $claimed->label . ' has expired.';

                continue;
            }
            $key = $this->key($agent, $keyId);
            if ($key === null) {
                $refusals['key_not_found'] = 'Your profile publishes no key with the id the signature ' . $claimed->label . ' names.';

                continue;
            }
            if (!PublicJwk::isChecked($key)) {
                $refusals['algorithm_unsupported'] = 'The key of the signature ' . $claimed->label . ' is not one this shop checks: ES256, ES384 or Ed25519, for signing.';

                continue;
            }
            if (self::holds($claimed, $message, $key)) {
                return;
            }
            $refusals['signature_invalid'] = 'The signature ' . $claimed->label . ' is not the one its key makes of this request.';
        }
        foreach (['signature_invalid' => 401, 'algorithm_unsupported' => 400, 'key_not_found' => 401] as $code => $status) {
            if (isset($refusals[$code])) {
                throw new UcpError($status, $code, $refusals[$code]);
            }
        }

        throw new UcpError(401, 'signature_invalid', 'No signature covers the whole request: ' . implode(', ', $needed) . ', with a keyid and without tag or alg.');
    }

    /**
     * What a signature of the request must cover.
     *
     * @return list<string>
     */
    private static function needed(SignedMessage $message): array
    {
        $needed = ['@method', '@authority', '@path'];
        if ($message->query !== '') {
            $needed[] = '@query';
        }
        if ($message->body !== '') {
            $needed[] = 'content-digest';
            $needed[] = 'content-type';
        }
        foreach (['ucp-agent', 'signature-agent', 'idempotency-key'] as $field) {
            if (isset($message->headers[$field])) {
                $needed[] = $field;
            }
        }

        return $needed;
    }

    /**
     * The profile's key of that id; one the kept profile does not have is looked for in the profile read anew.
     *
     * @return array<string, mixed>|null
     */
    private function key(string $agent, string $keyId): ?array
    {
        foreach ([false, true] as $anew) {
            foreach ($this->profiles->keys($agent, $anew) as $key) {
                if (($key['kid'] ?? null) === $keyId) {
                    return $key;
                }
            }
        }

        return null;
    }

    /** @param array<string, mixed> $key */
    private static function holds(ClaimedSignature $claimed, SignedMessage $message, array $key): bool
    {
        $base = MessageSignatures::base($claimed, $message);

        return $base !== null && PublicJwk::verifies($key, $base, $claimed->signature);
    }
}
