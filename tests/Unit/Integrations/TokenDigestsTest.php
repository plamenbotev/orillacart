<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Integrations;

use OrillaCart\Shared\Domain\IssuedTokens;
use PHPUnit\Framework\TestCase;

/**
 * PLAN 1128: how a secret the shop hands out is kept has one owner, IssuedTokens::digest(): the OAuth tokens, an
 * API key's secret and an authorization code, the shop's and the agents' link codes alike. Each was digested in
 * its own place, so a change to how one is kept would have left the others behind. PLAN 1164: a cart's token and
 * its recovery link's, an account confirmation's, an upload's and a gift card's code too.
 */
final class TokenDigestsTest extends TestCase
{
    public function testSecretsAndCodesAreDigestedByTheOneOwner(): void
    {
        $root = \dirname(__DIR__, 3) . '/src';
        $own = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)) as $file) {
            if (!$file instanceof \SplFileInfo || $file->getExtension() !== 'php' || $file->getPathname() === $root . '/Shared/Domain/IssuedTokens.php') {
                continue;
            }
            $source = (string) file_get_contents($file->getPathname());
            if (preg_match_all('/hash\(\s*\'sha256\'\s*,\s*\$(?:secret|code|token|this->code|this->token|accessToken|refreshToken|access|refresh)\s*\)/', $source, $found) > 0) {
                $own[] = substr($file->getPathname(), \strlen($root) + 1) . ': ' . implode(', ', $found[0]);
            }
        }

        self::assertSame([], $own, 'keep a secret or a code the shop hands out by IssuedTokens::digest()');
    }

    public function testTheDigestIsTheOneKeptBeforeSoStoredSecretsStillOpen(): void
    {
        self::assertSame(hash('sha256', 'oac_0123'), IssuedTokens::digest('oac_0123'));
    }
}
