<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Application;

use OrillaCartExtensions\Scripting\Application\Dto\TestResult;

/**
 * Runs a script's tests so that what each one wrote in the shop is undone after it: the records, products,
 * customers and orders it made. Whoever runs tests against a shop (the Extensions screen, the command line)
 * runs them through this, so none of them leaves a test's things behind (PLAN 1039).
 */
interface TestIsolation
{
    /**
     * For one run of tests: what ScriptTests::run takes as `$isolate`. It runs a test (by its name) and undoes
     * what it wrote; once the shop's database has refused a write, the tests after it are reported as not run.
     *
     * @return callable(\Closure(): TestResult, string): TestResult
     */
    public function forARun(): callable;
}
