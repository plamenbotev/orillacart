<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application;

use OrillaCart\Extension\Data\Transactions;
use OrillaCartExtensions\Scripting\Application\Dto\TestResult;
use OrillaCartExtensions\Scripting\Application\TestIsolation;

/**
 * Each test in a transaction of the shop's database that is rolled back after it, with the object cache put back
 * as it was: the test's records, products, customers and orders are gone when it ends.
 */
final readonly class RolledBackTests implements TestIsolation
{
    /** Said of a test whose transaction was gone before it ended. */
    public const string NOT_UNDONE = 'The shop\'s database ended this test\'s transaction early (other work on the same rows, most often): what the test wrote after that may still be in the shop. Look for it, then run the tests again.';

    public function __construct(private Transactions $transactions, private ?RolledBackCaches $caches = null) {}

    public function forARun(): callable
    {
        // Once the shop's database refused a write, it takes no more in this request: the tests after are not run.
        return new class ($this->undone(...), fn(): bool => self::writes($this->transactions), $this->caches) {
            private ?string $broken = null;

            /**
             * @param \Closure(\Closure(): TestResult): TestResult $undone
             * @param \Closure(): bool                              $writes
             */
            public function __construct(private readonly \Closure $undone, private readonly \Closure $writes, private readonly ?RolledBackCaches $caches) {}

            /** @param \Closure(): TestResult $one */
            public function __invoke(\Closure $one, string $name): TestResult
            {
                if ($this->broken !== null) {
                    return new TestResult($name, false, \sprintf('Not run: the shop\'s database refused a write in "%s", and nothing more can be written until the tests run again.', $this->broken), null, [], [], []);
                }
                // A test's failures are its report's, not the live extension's (PLAN 1144).
                $result = ExtensionTestRun::during(fn(): TestResult => $this->caches === null ? ($this->undone)($one) : $this->caches->around(fn(): TestResult => ($this->undone)($one)));
                if ($result->message === RolledBackTests::NOT_UNDONE || !($this->writes)()) {
                    $this->broken = $result->name;
                }

                return $result;
            }
        };
    }

    /**
     * Runs a test inside a transaction of the shop's that ends by a throw, whatever the test did, so nothing of it is kept.
     *
     * @param \Closure(): TestResult $test
     */
    private function undone(\Closure $test): TestResult
    {
        $result = null;
        try {
            $this->transactions->run(static function () use ($test, &$result): never {
                $result = $test();

                throw new TestDone();
            });
        } catch (TestDone) {
        } catch (\Throwable $e) {
            // The rollback itself: the database had ended the transaction before, and what was written since is kept.
            if (!$result instanceof TestResult) {
                throw $e;
            }

            return new TestResult($result->name, false, self::NOT_UNDONE, null, $result->http, $result->jobs, $result->used, $result->effects);
        }

        return $result instanceof TestResult ? $result : throw new \LogicException('The test was not run.');
    }

    /** Whether the shop's database still takes writes in this request: one it refused may leave nothing written after it. */
    public static function writes(Transactions $transactions): bool
    {
        try {
            $transactions->run(static fn(): null => null);
        } catch (\Throwable) {
            return false;
        }

        return true;
    }
}
