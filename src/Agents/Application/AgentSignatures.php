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
 * the request has them. One that covers less is passed over, as is one with an `alg` (UCP takes the algorithm from
 * the key) or a `tag` other than Web Bot Auth's. The body is checked against its Content-Digest (SHA-256). One
 * good signature is enough; when none is, the request is refused.
 *
 * A signature made the Web Bot Auth way (PLAN 1015: `tag="web-bot-auth"`, its key named by thumbprint, `created`
 * and `expires` a day apart at most, covering the shop's host and the Signature-Agent member) is checked with
 * the keys of the same profile, never with a key directory the request points to: the profile is what names the
 * platform. One that covers the whole request counts as any other. One that covers only what Web Bot Auth asks
 * says who sent the request and not what was sent, so the request is taken as an unsigned one is: served unless
 * the owner, or what is asked for, wants a signature of the whole.
 *
 * Every signature of the whole request that holds is taken once (UsedSignatures), until it would expire anyway: a
 * copy of the request sent again, by whoever saw it on the way, with all of its signatures or one of them, is
 * refused, so an agent signs every request anew, a retry too. An ECDSA signature is one however it is written
 * (EcdsaForm).
 *
 * A request without signatures is taken as before unless the owner asks for signatures from every agent.
 */
final readonly class AgentSignatures
{
    /** The tag of a signature made the Web Bot Auth way. */
    private const string WEB_BOT_AUTH = 'web-bot-auth';
    private const int DAY = 86400;
    /** How long a signature that names no end holds after it was made. */
    private const int FRESH = 300;
    /** How far ahead of the shop's clock the signer's may be. */
    private const int SKEW = 60;

    public function __construct(
        private PlatformProfiles $profiles,
        private AgentCommerceSwitch $switch,
        private ClockInterface $clock,
        private UsedSignatures $used,
    ) {}

    /**
     * @param string $agent the profile the request names, whose keys sign it
     * @param bool   $must  whether what is asked for is given to a signed request only, whatever the owner chose
     *
     * @return bool whether a signature of the whole request proved it is the profile's; false for a request taken as
     *              an unsigned one is
     *
     * @throws UcpError 401 signature_missing, signature_invalid, key_not_found; 400 digest_mismatch,
     *                  algorithm_unsupported; and what reading the profile throws
     */
    public function check(SignedMessage $message, string $agent, bool $must = false): bool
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

            return false;
        }
        if (isset($message->headers['content-digest']) && MessageSignatures::bodyIsDigested($message, ['sha-256']) !== true) {
            throw new UcpError(400, 'digest_mismatch', 'The Content-Digest (sha-256) is not the digest of the body sent.');
        }
        $undigested = $message->body !== '' && !isset($message->headers['content-digest']);
        $needed = self::needed($message);
        $now = $this->clock->now()->getTimestamp();
        $refusals = [];
        // A Web Bot Auth signature that holds but covers only part of the request: who sent it, not what was sent.
        $named = false;
        $asked = false;
        /** @var array<string, ClaimedSignature> $proofs the whole-request signatures that hold, by their one form */
        $proofs = [];
        foreach (MessageSignatures::claimed($input, $signature) as $claimed) {
            $keyId = $claimed->keyId();
            $tag = $claimed->parameters['tag'] ?? null;
            if ($keyId === null || isset($claimed->parameters['alg']) || ($tag !== null && $tag !== self::WEB_BOT_AUTH)) {
                continue;
            }
            $covered = $tag === null ? $claimed->components : array_map(MessageSignatures::field(...), $claimed->components);
            $whole = array_diff($needed, $covered) === [];
            if ($tag === null ? !$whole : !self::isWebBotAuth($claimed, $covered, $message)) {
                continue;
            }
            $asked = $asked || !$whole;
            $stale = self::stale($claimed, $now);
            if ($stale !== null) {
                $refusals['signature_invalid'] = 'The signature ' . $claimed->label . ' ' . $stale;

                continue;
            }
            $key = $this->key($agent, $keyId, $tag !== null);
            if ($key === null) {
                $refusals['key_not_found'] = 'Your profile publishes no key with the id the signature ' . $claimed->label . ' names.';

                continue;
            }
            if (!PublicJwk::isChecked($key)) {
                $refusals['algorithm_unsupported'] = 'The key of the signature ' . $claimed->label . ' is not one this shop checks: ES256, ES384 or Ed25519, for signing.';

                continue;
            }
            if (!self::holds($claimed, $message, $key)) {
                $refusals['signature_invalid'] = 'The signature ' . $claimed->label . ' is not the one its key makes of this request.';

                continue;
            }
            // One that names only the sender gives nothing an unsigned request lacks.
            if ($whole) {
                $proofs[EcdsaForm::of($key, $claimed->signature)] = $claimed;
            } else {
                $named = true;
            }
        }
        // Each is taken once: a copy of the request sent again, by whoever saw it on the way, is not the agent's,
        // whichever of its signatures it carries.
        foreach ($proofs as $form => $claimed) {
            if (!$this->used->claim((string) $form, self::until($claimed))) {
                throw new UcpError(401, 'signature_invalid', 'The signature ' . $claimed->label . ' was sent already: sign every request anew, a retry too.');
            }
        }
        if ($proofs !== []) {
            return true;
        }
        // A body nobody gave a digest of, in a request that claims a signature of the whole of it.
        if ($undigested && !$asked) {
            throw new UcpError(400, 'digest_mismatch', 'The Content-Digest (sha-256) is not the digest of the body sent.');
        }
        foreach (['signature_invalid' => 401, 'algorithm_unsupported' => 400, 'key_not_found' => 401] as $code => $status) {
            if (isset($refusals[$code])) {
                throw new UcpError($status, $code, $refusals[$code]);
            }
        }
        if (!$named) {
            throw new UcpError(401, 'signature_invalid', 'No signature covers the whole request: ' . implode(', ', $needed) . ', with a keyid and without alg.');
        }
        if ($must || $this->switch->signaturesRequired()) {
            throw new UcpError(401, 'signature_missing', 'Your Web Bot Auth signature covers only part of the request, and ' . ($must ? 'this is answered' : 'this shop answers') . ' only to a signature of the whole of it: cover ' . implode(', ', $needed) . '.');
        }

        return false;
    }

    /**
     * Why a signature is too old or too new to hold, or null when its time holds: it says when it was made (created),
     * not after now (with a minute for clocks that differ), and it ends when it says (expires), a day after it was
     * made at most; one that says no end holds for five minutes. So a signature someone copied off the wire cannot be
     * sent again for long.
     */
    private static function stale(ClaimedSignature $claimed, int $now): ?string
    {
        $created = $claimed->created();
        $expires = $claimed->expires();

        return match (true) {
            $created === null => 'says not when it was made: sign it with created.',
            $created > $now + self::SKEW => 'was made later than now: check the signer\'s clock.',
            $expires !== null && $expires <= $now => 'has expired.',
            $expires !== null && $expires - $created > self::DAY => 'lasts more than a day: let expires be at most a day after created.',
            $expires === null && $now - $created > self::FRESH => 'is more than five minutes old: sign each request as it is sent, or say when it ends with expires.',
            default => null,
        };
    }

    /** When a signature whose time holds stops holding: its expires, or five minutes after it was made. */
    private static function until(ClaimedSignature $claimed): \DateTimeImmutable
    {
        return new \DateTimeImmutable('@' . ($claimed->expires() ?? ((int) $claimed->created() + self::FRESH)));
    }

    /**
     * Whether the signature is one Web Bot Auth asks for: it says when it was made and when it ends, a day apart
     * at most, covers the shop it was sent to, and the member of Signature-Agent that names its sender when the
     * request has that field.
     *
     * @param list<string> $covered the fields and derived components it covers
     */
    private static function isWebBotAuth(ClaimedSignature $claimed, array $covered, SignedMessage $message): bool
    {
        $created = $claimed->created();
        $expires = $claimed->expires();

        return $created !== null && $expires !== null && $expires > $created && $expires - $created <= self::DAY
            && array_intersect(['@authority', '@target-uri'], $covered) !== []
            && (!isset($message->headers['signature-agent']) || \in_array('signature-agent', $covered, true));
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
     * The profile's key of that id (its `kid`, or, as Web Bot Auth names a key, its thumbprint); one the kept profile does not have is looked for in the profile read anew.
     *
     * @return array<string, mixed>|null
     */
    private function key(string $agent, string $keyId, bool $byThumbprint = false): ?array
    {
        foreach ([false, true] as $anew) {
            foreach ($this->profiles->keys($agent, $anew) as $key) {
                if ($byThumbprint ? PublicJwk::thumbprint($key) === $keyId : ($key['kid'] ?? null) === $keyId) {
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
