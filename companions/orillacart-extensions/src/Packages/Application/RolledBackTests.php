<?php

declare(strict_types=1);

namespace OrillaCart\Packages\Application;

use OrillaCart\Records\Application\ObjectStore;
use OrillaCart\Scripting\Application\Dto\TestResult;
use OrillaCart\Scripting\Application\TestIsolation;

/**
 * Each test in a transaction of the shop's database that is rolled back after it, with the object cache put back
 * as it was: the test's records, products, customers and orders are gone when it ends.
 */
final readonly class RolledBackTests implements TestIsolation
{
    public function __construct(private ObjectStore $objects, private ?RolledBackCaches $caches = null) {}

    public function forARun(): callable
    {
        // Once the shop's database refused a write, it takes no more in this request: the tests after are not run.
        return new class ($this->objects, $this->caches) {
            private ?string $broken = null;

            public function __construct(private readonly ObjectStore $objects, private readonly ?RolledBackCaches $caches) {}

            /** @param \Closure(): TestResult $one */
            public function __invoke(\Closure $one, string $name): TestResult
            {
                if ($this->broken !== null) {
                    return new TestResult($name, false, \sprintf('Not run: the shop\'s database refused a write in "%s", and nothing more can be written until the tests run again.', $this->broken), null, [], [], []);
                }
                // A test's failures are its report's, not the live extension's (PLAN 1144).
                $result = ExtensionTestRun::during(fn(): TestResult => $this->caches === null ? $this->objects->isolated($one) : $this->caches->around(fn(): TestResult => $this->objects->isolated($one)));
                if (!$this->objects->intact()) {
                    $this->broken = $result->name;
                }

                return $result;
            }
        };
    }
}
