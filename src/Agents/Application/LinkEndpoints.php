<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Application;

/** The addresses of the sign-in a buyer links their account through (design 76). */
interface LinkEndpoints
{
    /** The issuer; null on a site that can offer none: no pretty permalinks, or plain http beyond this machine. */
    public function issuer(): ?string;

    /** The storefront page where the buyer says yes or no. */
    public function authorization(): string;

    public function token(): string;

    public function revocation(): string;

    /** Where the UCP endpoints' resource metadata is (RFC 9728). */
    public function resourceMetadata(): string;
}
