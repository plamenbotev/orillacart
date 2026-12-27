<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Unit\Scripting;

use OrillaCartExtensions\Scripting\Application\Context;
use OrillaCartExtensions\Scripting\Application\Dto\Budget;
use OrillaCartExtensions\Scripting\Application\Host\Builtins;
use OrillaCartExtensions\Scripting\Application\Host\CryptoFunctions;
use OrillaCartExtensions\Scripting\Application\Host\EncodingFunctions;
use OrillaCartExtensions\Scripting\Application\Host\RegexFunctions;
use OrillaCartExtensions\Scripting\Application\Host\TimeFunctions;
use OrillaCartExtensions\Scripting\Application\Host\WebhookFunctions;
use OrillaCartExtensions\Scripting\Application\HostCatalog;
use OrillaCartExtensions\Scripting\Domain\BudgetExceeded;
use OrillaCartExtensions\Scripting\Domain\EmptyMap;
use OrillaCartExtensions\Scripting\Domain\Money;
use OrillaCartExtensions\Scripting\Domain\Ops;
use OrillaCartExtensions\Scripting\Domain\ScriptError;
use OrillaCartExtensions\Scripting\Domain\ScriptFailure;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * Every operator, filter, test and function of the language given every pair of a set of values, the awkward ones
 * among them (the largest numbers, bytes that are no text, money, functions, a list holding itself). Each answers
 * a value or the script's own error: nothing of PHP's (a TypeError, a warning, a number that is no number) comes
 * through, and no error's message is anything but text. Hand-written cases found what their author thought of;
 * this found the rest (PLAN 832), and a new filter or function is held to the same by being in the lists it reads.
 */
final class EveryValueTest extends TestCase
{
    /** @var array<string, string> what broke, one of each kind */
    private array $broken = [];

    protected function setUp(): void
    {
        set_error_handler(static fn(int $level, string $message, string $file, int $line): never => throw new \ErrorException($message, 0, $level, $file, $line));
    }

    protected function tearDown(): void
    {
        restore_error_handler();
    }

    public function testEveryOperationAnswersAValueOrTheScriptsError(): void
    {
        $pool = self::values();
        $names = array_keys($pool);
        $ofTwo = ['add' => Ops::add(...), 'sub' => Ops::sub(...), 'mul' => Ops::mul(...), 'div' => Ops::div(...), 'pow' => Ops::pow(...), 'intdiv' => Ops::intdiv(...), 'mod' => Ops::mod(...), 'cmp' => Ops::cmp(...), 'eq' => Ops::eq(...), 'concat' => Ops::concat(...), 'in' => Ops::in(...), 'startsWith' => Ops::startsWith(...), 'endsWith' => Ops::endsWith(...), 'range' => Ops::range(...), 'get' => Ops::get(...)];
        foreach ($ofTwo as $operation => $does) {
            foreach ($names as $a) {
                foreach ($names as $b) {
                    $this->attempt("{$operation}({$a}, {$b})", static fn(): mixed => $does($pool[$a], $pool[$b]));
                }
            }
        }
        $ofOne = ['truthy' => Ops::truthy(...), 'neg' => Ops::neg(...), 'key' => Ops::key(...), 'text' => Ops::text(...), 'plain' => Ops::plain(...), 'pack' => Ops::pack(...), 'json' => Ops::json(...), 'kind' => Ops::kind(...)];
        foreach ($ofOne as $operation => $does) {
            foreach ($names as $a) {
                $this->attempt("{$operation}({$a})", static fn(): mixed => $does($pool[$a]));
            }
        }
        foreach ($names as $a) {
            foreach ($names as $key) {
                $this->attempt("{$a}[{$key}] = 1", static function () use ($pool, $a, $key): mixed {
                    $into = $pool[$a];

                    return Ops::assign($into, [$pool[$key]], 1);
                });
                $this->attempt("{$a}[{$key}][0] = 1", static function () use ($pool, $a, $key): mixed {
                    $into = $pool[$a];

                    return Ops::assign($into, [$pool[$key], 0], 1);
                });
            }
        }
        foreach (Ops::TESTS as $test) {
            foreach ($names as $a) {
                foreach ($test === 'has' ? $names : ['null'] as $b) {
                    $this->attempt("{$a} is {$test}({$b})", static fn(): mixed => Ops::test($test, $pool[$a], $test === 'has' ? [$pool[$b]] : []));
                }
            }
        }
        self::assertSame([], $this->broken);
    }

    public function testEveryFilterAnswersAValueOrTheScriptsError(): void
    {
        $pool = self::values();
        $names = array_keys($pool);
        $third = array_intersect_key($pool, ['null' => 0, 'zero' => 0, '"a"' => 0, 'bytes' => 0, 'function' => 0, 'list' => 0]);
        foreach (Ops::FILTERS as $filter) {
            $most = Ops::FILTER_ARGUMENTS[$filter][1];
            foreach ($names as $a) {
                $this->attempt("{$a}|{$filter}", static fn(): mixed => Ops::filter($filter, $pool[$a], []));
                foreach ($most >= 1 ? $names : [] as $b) {
                    $this->attempt("{$a}|{$filter}({$b})", static fn(): mixed => Ops::filter($filter, $pool[$a], [$pool[$b]]));
                    foreach ($most >= 2 ? $third : [] as $c => $last) {
                        $this->attempt("{$a}|{$filter}({$b}, {$c})", static fn(): mixed => Ops::filter($filter, $pool[$a], [$pool[$b], $last]));
                    }
                }
            }
        }
        self::assertSame([], $this->broken);
    }

    public function testEveryFunctionAnswersAValueOrTheScriptsError(): void
    {
        $pool = self::values();
        $names = array_keys($pool);
        $third = array_intersect_key($pool, ['null' => 0, 'zero' => 0, '"a"' => 0, 'bytes' => 0, 'function' => 0, 'list' => 0]);
        $clock = new MockClock('2026-12-10 12:00:00');
        $functions = [...new Builtins()->functions(), ...new CryptoFunctions()->functions(), ...new TimeFunctions($clock)->functions(), ...new RegexFunctions()->functions(), ...new EncodingFunctions()->functions(), ...new WebhookFunctions($clock)->functions()];
        $context = new Context(HostCatalog::of($functions), new Budget(steps: PHP_INT_MAX, seconds: 1e9, calls: PHP_INT_MAX));
        foreach ($functions as $function) {
            $name = $function->name;
            $least = $function->leastArguments;
            $most = min(3, $function->mostArguments ?? 3);
            if ($least === 0) {
                $this->attempt("{$name}()", static fn(): mixed => $context->call($name, []));
            }
            foreach ($most >= 1 ? $names : [] as $a) {
                if ($least <= 1) {
                    $this->attempt("{$name}({$a})", static fn(): mixed => $context->call($name, [$pool[$a]]));
                }
                foreach ($most >= 2 ? $names : [] as $b) {
                    if ($least <= 2) {
                        $this->attempt("{$name}({$a}, {$b})", static fn(): mixed => $context->call($name, [$pool[$a], $pool[$b]]));
                    }
                    foreach ($most >= 3 ? $third : [] as $c => $last) {
                        $this->attempt("{$name}({$a}, {$b}, {$c})", static fn(): mixed => $context->call($name, array_pad([$pool[$a], $pool[$b], $last], $least, $last)));
                    }
                }
            }
        }
        self::assertSame([], $this->broken);
    }

    /** @param \Closure(): mixed $work */
    private function attempt(string $what, \Closure $work): void
    {
        try {
            $answer = $work();
            if (\is_float($answer) && !is_finite($answer)) {
                $this->broke($what, 'gave ' . var_export($answer, true));
            }
        } catch (ScriptError|ScriptFailure $e) {
            if (!mb_check_encoding($e->getMessage(), 'UTF-8')) {
                $this->broke($what, 'an error whose message is not text');
            }
        } catch (BudgetExceeded) {
            // Stopped as a run is: an answer too.
        } catch (\Throwable $e) {
            $this->broke($what, $e::class . ': ' . $e->getMessage());
        }
    }

    private function broke(string $what, string $how): void
    {
        // One of each kind is enough to read, and to fix.
        $kind = preg_replace('/\d+/', 'N', $how) ?? $how;
        $this->broken[$kind] ??= "{$what}: {$how}";
    }

    /** @return array<string, mixed> */
    private static function values(): array
    {
        $itself = ['x'];
        for ($i = 0; $i < 12; ++$i) {
            $itself = [$itself, $itself];
        }

        return [
            'null' => null, 'true' => true, 'false' => false,
            'zero' => 0, 'one' => 1, 'minus one' => -1, 'largest' => PHP_INT_MAX, 'smallest' => PHP_INT_MIN, 'zero point' => 0.0, 'one and a half' => 1.5, 'a tenth under' => -0.1, 'huge' => 1e300, 'tiny' => 1e-300,
            '""' => '', '"a"' => 'a', '"0"' => '0', '"1.5"' => '1.5', '"a,b"' => 'a,b', '"é ü"' => 'é ü', 'bytes' => "a\xC3(b", 'nul' => "a\0b", 'pattern' => '/a+/', 'half a pattern' => '/(/', 'date' => '2026-12-10', '"tomorrow"' => 'tomorrow', '"EUR"' => 'EUR', '"sha256"' => 'sha256', 'long' => str_repeat('ab', 3000),
            '[]' => [], '{}' => EmptyMap::value(), 'map from 0' => Ops::mapOf(['x', 'y']), 'maps from 0' => ['m' => Ops::mapOf([Ops::mapOf([1]), EmptyMap::value()])], 'list' => [1, 2, 3], 'texts' => ['b', 'a'], '[null]' => [null], 'lists' => [[1], [2]], 'map' => ['a' => 1, 'b' => 'x'], 'numbered map' => [1 => 'x'], 'rows' => [['a' => 1], ['a' => 2]], 'mixed' => [1, 'a', null, [2], 1.5], 'itself' => $itself,
            'money' => Money::of('5'), 'small money' => Money::of('-0.01'), 'euros' => Ops::inCurrency(Money::of('2'), 'EUR'), 'most money' => Money::of('99999999999'), 'moneys' => [Money::of('1'), Money::of('2')], 'money and number' => [Money::of('1'), 1],
            'function' => static fn(mixed $value = null): mixed => $value, 'function of two' => static fn(mixed $a = null, mixed $b = null): mixed => $a, 'function of none' => static fn(): mixed => null,
        ];
    }
}
