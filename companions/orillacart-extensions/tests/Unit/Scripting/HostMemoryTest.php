<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Unit\Scripting;

use OrillaCartExtensions\Packages\Application\Host\ContractFunctions;
use OrillaCartExtensions\Scripting\Application\Host\Builtins;
use OrillaCartExtensions\Scripting\Application\Host\CryptoFunctions;
use OrillaCartExtensions\Scripting\Application\Host\EncodingFunctions;
use OrillaCartExtensions\Scripting\Application\Host\RegexFunctions;
use OrillaCartExtensions\Scripting\Application\Host\TimeFunctions;
use OrillaCartExtensions\Scripting\Application\Host\WebhookFunctions;
use OrillaCartExtensions\Scripting\Application\HostCatalog;
use OrillaCartExtensions\Tests\Fixtures\Scripting\HostMemory;
use OrillaCartExtensions\Tests\Fixtures\Scripting\RsaTestKeys;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * Every function of the script language's host, given the largest input the budget allows and shaped to make the
 * most of it, in a PHP of 128 MB (design 79, decision 6): it answers, or stops the run with a budget error, and
 * never takes PHP past its memory, which ends the whole request where no budget is counted (PLAN 1086).
 */
final class HostMemoryTest extends TestCase
{
    /** The cases whose input could make many times its size: these must stop the run, not answer. */
    private const array STOPPED = [
        'json.parse of small lists', 'json.parse of small lists, a megabyte', 'json.text of control characters',
        'regex.find of many whole-text groups', 'regex.find of many whole-text groups, a megabyte',
        'regex.find_all of whole-text lookaheads', 'regex.find_all of whole-text lookaheads, a megabyte',
        'regex.replace with overlapping groups', 'regex.replace with overlapping groups, a megabyte', 'regex.split of every letter',
        'time.format of long words', 'time.format of long words, a megabyte', 'url.encode of bytes escaped',
        'url.query of a long key over many values', 'url.query of a long key over many values, a megabyte', 'html.escape of quotes',
    ];

    public function testEveryHostFunctionStopsWithinItsBudgetInA128MegabytePhp(): void
    {
        HostMemory::check([self::class, 'child'], self::STOPPED);
    }

    /**
     * PLAN 1154: the cases were chosen by hand, and nothing said one was missing. Every function of the namespaces
     * this test builds has a case, but one that takes nothing, whose input cannot grow.
     */
    public function testEveryHostFunctionHereHasACase(): void
    {
        self::assertSame([], HostMemory::uncovered(self::catalog(), self::cases()), 'give each host function a case of its largest input');
    }

    /** Runs in the child PHP. */
    public static function child(): void
    {
        HostMemory::run(self::catalog(), self::cases());
    }

    /** The host's own functions and the extensions' contract helpers, on a fixed clock. */
    private static function catalog(): HostCatalog
    {
        $clock = new MockClock('2026-12-19 10:00:00', 'Europe/Sofia');

        return new HostCatalog([new Builtins(), new RegexFunctions(), new TimeFunctions($clock), new EncodingFunctions(), new CryptoFunctions(), new WebhookFunctions($clock), new class implements \OrillaCartExtensions\Scripting\Application\Host\HostNamespace {
            public function functions(): array
            {
                return new ContractFunctions()->functions();
            }
        }]);
    }

    /**
     * @return array<string, array{string, \Closure(int): list<mixed>}> each case's function, and its arguments
     *                                                                   made to about so many bytes
     */
    private static function cases(): array
    {
        $a = static fn(int $size): string => str_repeat('a', $size);
        $groups = '/' . str_repeat('(?=(a*))', 120) . '/';

        return [
            'json.parse of small lists' => ['json.parse', static fn(int $size): array => ['[' . str_repeat('[1],', intdiv($size, 4) - 1) . '[1]]']],
            'json.text of control characters' => ['json.text', static fn(int $size): array => [str_repeat("\x01", $size)]],
            'json.text of a long list' => ['json.text', static fn(int $size): array => [array_fill(0, intdiv($size, 16), 1)]],
            'regex.find of many whole-text groups' => ['regex.find', static fn(int $size): array => [$a($size), $groups]],
            'regex.find_all of whole-text lookaheads' => ['regex.find_all', static fn(int $size): array => [$a($size), '/(?=(a*))/']],
            'regex.replace with overlapping groups' => ['regex.replace', static fn(int $size): array => [str_repeat('b' . str_repeat('a', 999), intdiv($size, 1000)), '/(?=(a*))/', '$1']],
            'regex.replace with a function' => ['regex.replace', static fn(int $size): array => [$a($size), '/a/', static fn(mixed $match): string => 'bb']],
            'regex.split of every letter' => ['regex.split', static fn(int $size): array => [$a($size), '/(?=a)/']],
            'time.format of long words' => ['time.format', static fn(int $size): array => ['2026-12-19 10:00', str_repeat('r', $size)]],
            'time.parse of a long text' => ['time.parse', static fn(int $size): array => [$a($size)]],
            'time.add of a long amount' => ['time.add', static fn(int $size): array => ['2026-12-19', $a($size)]],
            'time.diff of long texts' => ['time.diff', static fn(int $size): array => [$a($size), '2026-12-19']],
            'url.encode of bytes escaped' => ['url.encode', static fn(int $size): array => [str_repeat("\x01", $size)]],
            'url.decode of a long text' => ['url.decode', static fn(int $size): array => [str_repeat('%41', intdiv($size, 3))]],
            'url.query of a long key over many values' => ['url.query', static fn(int $size): array => [[str_repeat("\x01", intdiv($size, 2)) => array_fill(0, 1000, 'x')]]],
            'url.query of many values' => ['url.query', static fn(int $size): array => [array_fill(0, intdiv($size, 64), "\x01")]],
            'base64.encode of a long text' => ['base64.encode', static fn(int $size): array => [$a($size)]],
            'base64.decode of a long text' => ['base64.decode', static fn(int $size): array => [$a($size)]],
            'crypto.hash of a long text' => ['crypto.hash', static fn(int $size): array => ['sha256', $a($size)]],
            'crypto.hmac of a long text' => ['crypto.hmac', static fn(int $size): array => ['sha256', $a($size), $a(1000)]],
            'crypto.sign of a long text' => ['crypto.sign', static fn(int $size): array => ['rsa-sha256', $a($size), RsaTestKeys::made()[0]]],
            'crypto.sign with a long key' => ['crypto.sign', static fn(int $size): array => ['rsa-sha256', 'a', "-----BEGIN PRIVATE KEY-----\n" . $a($size) . "\n-----END PRIVATE KEY-----"]],
            'crypto.verify of a long text and signature' => ['crypto.verify', static fn(int $size): array => ['rsa-sha256', $a(intdiv($size, 2)), $a(intdiv($size, 2)), RsaTestKeys::made()[1]]],
            'crypto.equals of long texts' => ['crypto.equals', static fn(int $size): array => [$a($size), $a($size)]],
            'webhook.verify of a long Stripe header' => ['webhook.verify', static fn(int $size): array => [['raw' => '{}', 'headers' => ['stripe-signature' => 't=1,' . str_repeat(',', $size)]], 'whsec_x', 'stripe']],
            'webhook.verify of a long signature list' => ['webhook.verify', static fn(int $size): array => [['raw' => '{}', 'headers' => ['webhook-id' => 'x', 'webhook-timestamp' => '1797660000', 'webhook-signature' => str_repeat('a ', intdiv($size, 2))]], 'whsec_eA==', 'standard']],
            'html.escape of quotes' => ['html.escape', static fn(int $size): array => [str_repeat('"', $size)]],
            'len of a long text' => ['len', static fn(int $size): array => [$a($size)]],
            'keys of a long map' => ['keys', static fn(int $size): array => [array_fill_keys(array_map(strval(...), range(1, intdiv($size, 64))), 1)]],
            'values of a long map' => ['values', static fn(int $size): array => [array_fill_keys(array_map(strval(...), range(1, intdiv($size, 64))), 1)]],
            'min of a long list' => ['min', static fn(int $size): array => [array_fill(0, intdiv($size, 16), 1)]],
            'max of a long list' => ['max', static fn(int $size): array => [array_fill(0, intdiv($size, 16), 1)]],
            'crypto.random of many bytes' => ['crypto.random', static fn(int $size): array => [$size]],
            'refused of a long message' => ['refused', static fn(int $size): array => [$a($size), [$a(intdiv($size, 2))]]],
            'unavailable of a long message' => ['unavailable', static fn(int $size): array => [$a($size), [$a(intdiv($size, 2))]]],
            'settings.get of a long key' => ['settings.get', static fn(int $size): array => [$a($size)]],
            'cart.refuse of a long message' => ['cart.refuse', static fn(int $size): array => [$a($size)]],
            'cart.refuse_line of a long message' => ['cart.refuse_line', static fn(int $size): array => [1, $a($size)]],
            'fee.of of a long label' => ['fee.of', static fn(int $size): array => [$a($size), '1.00']],
            'price.adjustment of a long label' => ['price.adjustment', static fn(int $size): array => [$a($size), '-1.00', null, $a(intdiv($size, 2))]],
            'home.tile of long words' => ['home.tile', static fn(int $size): array => [$a(intdiv($size, 2)), $a(intdiv($size, 2)), $a(intdiv($size, 2))]],
            'home.line of a long text' => ['home.line', static fn(int $size): array => [$a($size)]],
            'str of a long text' => ['str', static fn(int $size): array => [$a($size)]],
            'num of a long number' => ['num', static fn(int $size): array => [str_repeat('9', $size)]],
            'money of a long number' => ['money', static fn(int $size): array => [str_repeat('9', $size)]],
            'error of a long message' => ['error', static fn(int $size): array => [$a($size)]],
            'debug of a long text' => ['debug', static fn(int $size): array => [$a($size)]],
        ];
    }
}
