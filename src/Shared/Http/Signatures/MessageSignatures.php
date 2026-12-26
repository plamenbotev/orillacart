<?php

declare(strict_types=1);

namespace OrillaCart\Shared\Http\Signatures;

/**
 * HTTP Message Signatures (RFC 9421), the part a receiver needs: reading the signatures a request states, and the
 * text each one signed (its signature base), made from the request as it came.
 *
 * What is understood is listed, and the rest makes a signature unreadable, never half-read: the derived components
 * of COMPONENTS, fields by their plain name (no parameters on a component: no `;sf`, `;bs`, `;req`), one member of
 * a field of KEYED (`"signature-agent";key="sig1"`, as Web Bot Auth covers it), and the parameters of PARAMETERS.
 * A signature that covers or states anything else is not one this shop can check, and is left out, as one that
 * fails is.
 */
final class MessageSignatures
{
    public const array COMPONENTS = ['@method', '@authority', '@path', '@query', '@target-uri', '@scheme'];
    /** The dictionary fields one member of which may be covered, the member a plain string. */
    public const array KEYED = ['signature-agent'];
    public const array PARAMETERS = ['created', 'expires', 'keyid', 'alg', 'nonce', 'tag'];
    /** A request states a handful at most; whatever is past that is not read. */
    private const int MOST = 8;
    private const int MOST_BYTES = 8192;

    /**
     * The signatures the two fields state, each with its bytes. One stated without bytes, or not understood, is
     * left out.
     *
     * @return list<ClaimedSignature>
     */
    public static function claimed(string $signatureInput, string $signature): array
    {
        if (\strlen($signatureInput) > self::MOST_BYTES || \strlen($signature) > self::MOST_BYTES) {
            return [];
        }
        $bytes = [];
        foreach (self::members($signature) as $label => $member) {
            if (preg_match('/^:([A-Za-z0-9+\/]*={0,2}):$/D', $member, $found) === 1 && ($decoded = base64_decode($found[1], true)) !== false && $decoded !== '') {
                $bytes[$label] = $decoded;
            }
        }
        $claimed = [];
        foreach (self::members($signatureInput) as $label => $member) {
            $read = isset($bytes[$label]) ? self::innerList($member) : null;
            if ($read !== null && \count($claimed) < self::MOST) {
                $claimed[] = new ClaimedSignature($label, $read['components'], $read['parameters'], $read['stated'], $bytes[$label]);
            }
        }

        return $claimed;
    }

    /**
     * The text the signature signed, made from the message; null when it covers what the message has not.
     */
    public static function base(ClaimedSignature $claimed, SignedMessage $message): ?string
    {
        $lines = [];
        foreach ($claimed->components as $component) {
            $value = match ($component) {
                '@method' => strtoupper($message->method),
                '@authority' => strtolower($message->authority),
                '@path' => $message->path === '' ? '/' : $message->path,
                '@query' => '?' . $message->query,
                '@scheme' => 'https',
                '@target-uri' => 'https://' . strtolower($message->authority) . ($message->path === '' ? '/' : $message->path) . ($message->query === '' ? '' : '?' . $message->query),
                default => str_contains($component, ';') ? self::member($component, $message) : $message->headers[$component] ?? null,
            };
            if ($value === null || preg_match('/[\r\n]/', $value) === 1) {
                return null;
            }
            $lines[] = self::identifier($component) . ': ' . $value;
        }
        $lines[] = '"@signature-params": ' . $claimed->stated;

        return implode("\n", $lines);
    }

    /** The field a component covers: its own name, without the member it picks. */
    public static function field(string $component): string
    {
        return explode(';', $component, 2)[0];
    }

    /** A component as a signature states it: `"@method"`, `"signature-agent";key="sig1"`. */
    private static function identifier(string $component): string
    {
        [$name, $parameter] = explode(';', $component, 2) + [1 => null];

        return '"' . $name . '"' . ($parameter === null ? '' : ';' . $parameter);
    }

    /**
     * The member of a dictionary field that a component such as `signature-agent;key="sig1"` covers, when it is a
     * plain string: written as it came, which is how such a string is signed.
     */
    private static function member(string $component, SignedMessage $message): ?string
    {
        if (preg_match('/^([a-z0-9_.-]+);key="([a-z*][a-z0-9_.*-]*)"$/D', $component, $found) !== 1 || !isset($message->headers[$found[1]])) {
            return null;
        }
        $value = self::members($message->headers[$found[1]])[$found[2]] ?? null;

        return $value !== null && preg_match('/^"(?:[\x20\x21\x23-\x5b\x5d-\x7e]|\\\\["\\\\])*"$/D', $value) === 1 ? $value : null;
    }

    /**
     * Whether the body is the one the Content-Digest field names (RFC 9530): every digest it gives in an algorithm
     * known here matches, and there is at least one. Null when the message has no such field.
     *
     * @param list<'sha-256'|'sha-512'> $algorithms the ones the caller takes
     */
    public static function bodyIsDigested(SignedMessage $message, array $algorithms = ['sha-256', 'sha-512']): ?bool
    {
        $field = $message->headers['content-digest'] ?? null;
        if ($field === null) {
            return null;
        }
        $checked = 0;
        foreach (self::members($field) as $algorithm => $member) {
            $hash = ['sha-256' => 'sha256', 'sha-512' => 'sha512'][$algorithm] ?? null;
            if ($hash === null || !\in_array($algorithm, $algorithms, true)) {
                continue;
            }
            if (preg_match('/^:([A-Za-z0-9+\/]*={0,2}):$/D', $member, $found) !== 1 || !hash_equals(hash($hash, $message->body, true), (string) base64_decode($found[1], true))) {
                return false;
            }
            ++$checked;
        }

        return $checked > 0;
    }

    /**
     * A dictionary field's members by key (RFC 8941), each as written; a key written twice keeps the last. Commas
     * inside a string or between parentheses do not split.
     *
     * @return array<string, string>
     */
    private static function members(string $field): array
    {
        $members = [];
        $member = '';
        $inString = false;
        $depth = 0;
        $length = \strlen($field);
        for ($i = 0; $i <= $length; ++$i) {
            $char = $i < $length ? $field[$i] : ',';
            if ($inString) {
                if ($char === '\\' && $i + 1 < $length) {
                    $member .= $char . $field[++$i];

                    continue;
                }
                $inString = $char !== '"';
            } elseif ($char === '"') {
                $inString = true;
            } elseif ($char === '(') {
                ++$depth;
            } elseif ($char === ')') {
                --$depth;
            } elseif ($char === ',' && $depth === 0) {
                if (preg_match('/^\s*([a-z*][a-z0-9_.*-]*)=(.+?)\s*$/sD', $member, $found) === 1) {
                    $members[$found[1]] = $found[2];
                }
                $member = '';

                continue;
            }
            $member .= $char;
        }

        return $members;
    }

    /**
     * A Signature-Input member: `("@method" "content-digest");created=1618884473;keyid="k"`.
     *
     * @return array{components: list<string>, parameters: array<string, int|string>, stated: string}|null
     */
    private static function innerList(string $member): ?array
    {
        if (preg_match('/^\(\s*((?:"[a-z0-9@_.-]+"(?:;key="[a-z*][a-z0-9_.*-]*")?\s*)*)\)((?:;[a-z*][a-z0-9_.*-]*=(?:-?\d{1,15}|"(?:[\x20\x21\x23-\x5b\x5d-\x7e]|\\\\["\\\\])*"|[A-Za-z*][A-Za-z0-9!#$%&\'*+.^_`|~:\/-]*))*)$/D', $member, $found) !== 1) {
            return null;
        }
        preg_match_all('/"([a-z0-9@_.-]+)"(?:;key="([a-z*][a-z0-9_.*-]*)")?/', $found[1], $names, \PREG_SET_ORDER);
        $components = [];
        foreach ($names as $named) {
            $keyed = ($named[2] ?? '') !== '';
            if ((str_starts_with($named[1], '@') && !\in_array($named[1], self::COMPONENTS, true)) || ($keyed && !\in_array($named[1], self::KEYED, true))) {
                return null;
            }
            $components[] = $keyed ? $named[1] . ';key="' . $named[2] . '"' : $named[1];
        }
        if ($components === [] || \count($components) !== \count(array_unique($components))) {
            return null;
        }
        $parameters = [];
        $stated = '(' . implode(' ', array_map(self::identifier(...), $components)) . ')';
        preg_match_all('/;([a-z*][a-z0-9_.*-]*)=(-?\d{1,15}|"(?:[^"\\\\]|\\\\.)*"|[A-Za-z*][^;]*)/', $found[2], $pairs, \PREG_SET_ORDER);
        foreach ($pairs as [, $name, $value]) {
            if (!\in_array($name, self::PARAMETERS, true) || isset($parameters[$name])) {
                return null;
            }
            $parameters[$name] = match (true) {
                $value[0] === '"' => stripslashes(substr($value, 1, -1)),
                preg_match('/^-?\d+$/D', $value) === 1 => (int) $value,
                default => $value,
            };
            $stated .= ';' . $name . '=' . $value;
        }

        return ['components' => $components, 'parameters' => $parameters, 'stated' => $stated];
    }
}
