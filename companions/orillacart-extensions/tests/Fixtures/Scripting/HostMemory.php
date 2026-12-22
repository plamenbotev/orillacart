<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Scripting;

use OrillaCart\Scripting\Application\Context;
use OrillaCart\Scripting\Application\Dto\Budget;
use OrillaCart\Scripting\Application\Dto\Grant;
use OrillaCart\Scripting\Application\HostCatalog;
use OrillaCart\Scripting\Domain\BudgetExceeded;
use OrillaCart\Scripting\Domain\Catchable;
use OrillaCart\Scripting\Domain\LimitReached;
use PHPUnit\Framework\Assert;

/**
 * Host functions given the largest input the budget allows, in a PHP of 128 MB (design 79, decision 6): each
 * answers, or stops the run with a budget error, and never takes PHP past its memory, which ends the whole request
 * where no budget is counted (PLAN 1086, 1161). The cases run in a PHP of their own, so one that ends it is named.
 */
final class HostMemory
{
    private const int MB = 1024 * 1024;

    /** How a stand-in of the shop says a case reached it: thrown as a \LogicException with this at its start. */
    public const string REACHED = 'Reached the shop: ';

    /**
     * Runs the test's child (a public static method that calls run()) in a PHP of 128 MB, and holds it to the
     * rules: PHP ended no case, every case answered, was refused or stopped, and the ones named stopped within
     * the run's budget.
     *
     * @param array{class-string, string} $child
     * @param list<string>                $stopped the cases whose input could make many times its size
     */
    public static function check(array $child, array $stopped): void
    {
        // Composer's autoloader and the companions' own, as the tests' bootstrap loads them.
        $root = \dirname(__DIR__, 5);
        $code = 'require ' . var_export($root . '/vendor/autoload.php', true) . '; \\OrillaCart\\Platform\\Companion\\Companions::inSource(' . var_export($root, true) . '); \\' . $child[0] . '::' . $child[1] . '();';
        // What PHP says as it ends goes to a file: a pipe left unread while the other is read would fill and stop it.
        $errors = tmpfile();
        Assert::assertIsResource($errors);
        $process = proc_open([PHP_BINARY, '-d', 'memory_limit=128M', '-r', $code], [1 => ['pipe', 'w'], 2 => $errors], $pipes);
        Assert::assertIsResource($process);
        $out = (string) stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $exit = proc_close($process);
        rewind($errors);
        $err = mb_strimwidth((string) stream_get_contents($errors), 0, 20000, '…');
        fclose($errors);

        $outcomes = [];
        $last = null;
        foreach (explode("\n", trim($out)) as $line) {
            if (str_starts_with($line, 'case ')) {
                $last = substr($line, 5);
            } elseif (str_starts_with($line, 'done ') && $last !== null) {
                $outcomes[$last] = substr($line, 5);
                $last = null;
            }
        }
        Assert::assertNull($last, \sprintf("PHP ended in \"%s\":\n%s%s", $last, $out, $err));
        Assert::assertSame(0, $exit, $out . $err);
        Assert::assertContains('finished', explode("\n", trim($out)), $out . $err);
        foreach ($stopped as $case) {
            Assert::assertArrayHasKey($case, $outcomes, $out);
            Assert::assertStringStartsWith('budget', $outcomes[$case], $case . ': ' . $outcomes[$case]);
        }
        foreach ($outcomes as $case => $outcome) {
            Assert::assertMatchesRegularExpression('/^(budget|error|limit|ok)/', $outcome, $case);
        }
    }

    /**
     * Runs in the child PHP: each case at about 16 MB and at a megabyte, its name before and its outcome after.
     * A stand-in of the shop that says the case reached it (REACHED) answers: the host made what it sends there
     * within its memory.
     *
     * @param array<string, array{string, \Closure(int): list<mixed>}> $cases
     */
    public static function run(HostCatalog $catalog, array $cases, Grant $grant = new Grant()): void
    {
        foreach ($cases as $name => [$function, $make]) {
            foreach (['' => 16 * self::MB - 64 * 1024, ', a megabyte' => self::MB] as $suffix => $size) {
                echo 'case ', $name, $suffix, "\n";
                $context = new Context($catalog, new Budget(seconds: 20.0), $grant);
                $args = $make($size);
                try {
                    $result = $context->call($function, $args);
                    $outcome = 'ok ' . get_debug_type($result);
                } catch (LimitReached $e) {
                    // The extension's hour, which a stand-in spent: what the call sends was made by then.
                    $outcome = 'limit ' . $e->getMessage();
                } catch (BudgetExceeded $e) {
                    $outcome = 'budget ' . $e->getMessage();
                } catch (Catchable $e) {
                    $outcome = 'error ' . $e->getMessage();
                } catch (\LogicException $e) {
                    if (!str_starts_with($e->getMessage(), self::REACHED)) {
                        throw $e;
                    }
                    $outcome = 'ok ' . $e->getMessage();
                }
                unset($args, $result, $context);
                gc_collect_cycles();
                echo 'done ', mb_strimwidth($outcome, 0, 300, '…'), "\n";
            }
        }
        echo "finished\n";
    }

    /**
     * The functions of the catalog that take something and have no case: one that takes nothing cannot be given
     * more. A case names a function as a script calls it (objects.ticket.find for objects.*.find).
     *
     * @param array<string, array{string, \Closure(int): list<mixed>}> $cases
     *
     * @return list<string>
     */
    public static function uncovered(HostCatalog $catalog, array $cases): array
    {
        $covered = [];
        foreach ($cases as [$function]) {
            $resolved = $catalog->resolve($function);
            Assert::assertNotNull($resolved, \sprintf('no host function "%s"', $function));
            $covered[] = $resolved[0]->name;
        }
        $missing = [];
        foreach ($catalog->all() as $name => $function) {
            if ($function->mostArguments !== 0 && !\in_array($name, $covered, true)) {
                $missing[] = $name;
            }
        }

        return $missing;
    }
}
