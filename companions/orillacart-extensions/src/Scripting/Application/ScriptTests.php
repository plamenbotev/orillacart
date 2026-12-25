<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Application;

use OrillaCartExtensions\Scripting\Application\Dto\Example;
use OrillaCartExtensions\Scripting\Application\Dto\Grant;
use OrillaCartExtensions\Scripting\Application\Dto\HostFunction;
use OrillaCartExtensions\Scripting\Application\Dto\RunSetup;
use OrillaCartExtensions\Scripting\Application\Dto\TestResult;
use OrillaCartExtensions\Scripting\Application\Dto\TestRun;
use OrillaCartExtensions\Scripting\Application\Host\EncodingFunctions;
use OrillaCartExtensions\Scripting\Application\Host\HostRules;
use OrillaCartExtensions\Scripting\Application\Host\TimeFunctions;
use OrillaCartExtensions\Scripting\Domain\BudgetExceeded;
use OrillaCartExtensions\Scripting\Domain\Money;
use OrillaCartExtensions\Scripting\Domain\Ops;
use OrillaCartExtensions\Scripting\Domain\ScriptError;
use OrillaCartExtensions\Scripting\Domain\ScriptFailure;
use Psr\Clock\ClockInterface;

/**
 * Runs a script's own `test "name" { … } fn() { … }` declarations, in the situation of the example one names
 * (Example), with what it writes itself over it. Each test gets a fresh instance of the class
 * whose `http.*` answer from the test's `http` map and refuse anything not in it, whose `time.*` stand at the
 * test's `now`, whose `settings.get` reads the test's `settings` over the grant's, and whose `jobs.push`
 * records instead of queuing. A function of the shop's runs as it says it does in tests (mail held, an order placed as a
 * test order, a search that finds what the test made), and one that takes a permission and says nothing of tests is
 * refused; what changes something is listed in the result's `effects`. The package layer
 * runs each test inside a transaction it rolls back, so records and field values leave no trace. For a request that may only read, the
 * package layer narrows the host so that every function that writes refuses, the recording stand-ins aside.
 */
final readonly class ScriptTests
{
    /** The stand-ins that only record what a test asked for: they reach no one and change nothing. */
    public const array RECORDED = ['http.get', 'http.post', 'http.put', 'http.patch', 'http.delete', 'jobs.push', 'jobs.cancel'];

    /** @param ClockInterface $clock the shop's: now for a test that stands at no moment, and the timezone a test's `now` is written in */
    public function __construct(private Scripts $scripts, private ClockInterface $clock) {}

    /**
     * @param TestRun|null $how undone after each, against which host, which recorded (TestRun); each as it is when null
     *
     * @return list<TestResult>
     *
     * @throws \InvalidArgumentException when the source does not compile
     */
    public function run(string $source, string $scope, Grant $grant, ?TestRun $how = null): array
    {
        $how ??= TestRun::plain();
        [$isolate, $debug, $secrets] = [$how->isolate, $how->debug, $how->secrets];
        $script = $this->scripts->load($source, $scope, RunSetup::granted($grant));
        $results = [];
        [$jobs, $settings] = self::declares($script);
        foreach ($script->manifest() as $declaration) {
            if ($declaration['kind'] !== 'test' || $declaration['handler'] === null) {
                continue;
            }
            $recorder = $debug !== null && ($declaration['name'] ?? 'test') === $debug ? new Recorder($secrets) : null;
            $handler = $declaration['handler'];
            $one = fn(): TestResult => $this->one($source, $scope, $grant, $declaration, static fn(CompiledScript $script): mixed => $script->run($handler), $how, $recorder, $jobs, $settings);
            $results[] = $isolate === null ? $one() : $isolate($one, $declaration['name'] ?? 'test');
        }
        // What an example shows is drawn too (design 93): a view that fails in a situation it is written for is a failed test.
        foreach ($how->draws === null ? [] : $how->examples as $example) {
            foreach ($example->shows as $view) {
                $results[] = $this->show($source, $scope, $grant, $how, $view, $example);
            }
        }

        return $results;
    }

    /**
     * One view drawn, as a test whose body only shows it: the result has what it drew, or says why it failed.
     *
     * @param array{kind: string, name: string, given: array<array-key, mixed>, product?: ?int} $view
     */
    public function show(string $source, string $scope, Grant $grant, TestRun $how, array $view, ?Example $example = null): TestResult
    {
        $draws = $how->draws;
        if ($draws === null) {
            throw new \LogicException('Nothing draws the views of this run.');
        }
        [$jobs, $settings] = self::declares($this->scripts->load($source, $scope, RunSetup::granted($grant)));
        $name = ($example === null ? '' : $example->name . ': ') . $view['kind'] . ' ' . $view['name'];
        $recorder = $how->debug === $name ? new Recorder($how->secrets) : null;
        $shown = null;
        $one = function () use ($source, $scope, $grant, $how, $view, $example, $jobs, $settings, $draws, $name, $recorder, &$shown): TestResult {
            return $this->one($source, $scope, $grant, ['name' => $name, 'props' => $example === null ? [] : ['example' => $example->name]], static function (CompiledScript $script) use ($draws, $view, &$shown): void {
                $shown = $draws($script, $view['kind'], $view['name'], $view['given'], $view['product'] ?? null);
            }, $how, $recorder, $jobs, $settings);
        };
        $result = $how->isolate === null ? $one() : ($how->isolate)($one, $name);

        return $result->ok && $shown !== null ? $result->showing($shown) : $result;
    }

    /**
     * What a test may push and set: the jobs the extension declares, and its settings, its providers' own among them.
     *
     * @return array{list<string>, list<string>}
     */
    private static function declares(CompiledScript $script): array
    {
        $jobs = [];
        $settings = [];
        foreach ($script->manifest() as $declaration) {
            if ($declaration['kind'] === 'job' && $declaration['handler'] !== null && \is_string($declaration['name'])) {
                $jobs[] = $declaration['name'];
            }
            foreach ([$declaration, ...array_filter(\is_array($declaration['nested'] ?? null) ? $declaration['nested'] : [], \is_array(...))] as $block) {
                if (($block['kind'] ?? null) === 'settings' && \is_array($block['props'] ?? null)) {
                    array_push($settings, ...array_map(strval(...), array_keys($block['props'])));
                }
            }
        }

        return [$jobs, $settings];
    }

    /**
     * @param array{name: ?string, props: array<string, mixed>, ...} $declaration
     * @param \Closure(CompiledScript): mixed                                   $body what the test does
     * @param list<string>                                                     $declaredJobs the jobs the extension declares
     * @param list<string>                                                     $declaredSettings the settings it declares, its providers' own among them
     */
    private function one(string $source, string $scope, Grant $grant, array $declaration, \Closure $body, TestRun $how, ?Recorder $recorder = null, array $declaredJobs = [], array $declaredSettings = []): TestResult
    {
        [$narrow, $examples] = [$how->narrow, $how->examples];
        $standsAt = null;
        $name = $declaration['name'] ?? 'test';
        $props = $declaration['props'];
        $http = [];
        $jobs = [];
        $effects = [];
        $fakes = self::doubles($this->scripts->catalog()->all(), $effects);
        $written = static fn(string $prop): array => \is_array($props[$prop] ?? null) ? $props[$prop] : [];
        $example = null;
        if (isset($props['example'])) {
            $of = Ops::text($props['example']);
            $example = $examples[$of] ?? null;
            $undeclared = array_diff(array_keys($example->settings ?? []), $declaredSettings);
            if ($example === null || $undeclared !== []) {
                return new TestResult($name, false, $example === null
                    ? \sprintf('There is no example "%s": the extension has %s.', $of, $examples === [] ? 'none; one is a file examples/' . $of . '.json' : implode(', ', array_keys($examples)))
                    : \sprintf('The example "%s" gives the setting "%s", which the extension does not declare.', $of, reset($undeclared)), null, [], [], []);
            }
        }
        $answers = new HttpAnswers($written('http'), $example);
        foreach (['get', 'post', 'put', 'patch', 'delete'] as $method) {
            $fakes[] = new HostFunction('http.' . $method, static function (Context $c, mixed $url, mixed $options = []) use (&$http, $answers, $method): array {
                // Refused as the shop would refuse it: a host not declared, an address not https, an option it has not.
                $url = Ops::text($url);
                HostRules::calledHost($url, $c->grant->hosts);
                if (parse_url($url, PHP_URL_SCHEME) !== 'https') {
                    throw new ScriptError('Calls out of the shop go over https.');
                }
                $options = HostRules::httpOptions('http.' . $method, $options);
                // The headers and the body are made as the shop makes them, so what it refuses is refused here.
                [$headers, $body] = HostRules::httpSent($options, $c->room());
                $url = EncodingFunctions::withQuery($url, $options['query'] ?? null, $c->room());
                $answer = $answers->answer(strtoupper($method), $url, $headers, $body);
                $http[] = ['method' => strtoupper($method), 'url' => $url, 'status' => $answer['status']];

                return $answer;
            }, 1, 2, '', 'http', HostFunction::HTTP, writes: true);
        }
        $mocked = [];
        try {
            array_push($fakes, ...$this->mocks($written('shop') + ($example->shop ?? []), $mocked));
        } catch (ScriptError $e) {
            return new TestResult($name, false, $e->getMessage(), null, [], [], []);
        }
        $clock = $this->clock;
        $fakes[] = new HostFunction('jobs.push', static function (Context $c, mixed $name, mixed $payload = null, mixed $options = null) use (&$jobs, $declaredJobs, $clock): string {
            // Refused as the shop would refuse it: a job not declared, an option it has not, a payload too large.
            $name = HostRules::jobName($name, $declaredJobs);
            $options = Ops::argument($options);
            HostRules::jobOptions($options, $c->now($clock->now()));
            HostRules::jobPayload($payload);
            $options = \is_string($options) ? ['at' => $options] : (\is_array($options) ? $options : []);
            $job = ['name' => $name, 'payload' => Ops::plain($payload), 'at' => ($options['at'] ?? null) === null ? null : Ops::text($options['at'])];
            if (($options['key'] ?? null) !== null) {
                $job['key'] = Ops::text($options['key']);
            }
            $jobs[] = $job;

            return $job['name'] . ':' . ($job['key'] ?? (string) \count($jobs));
        }, 1, 3, '', null, HostFunction::JOB, writes: true, takesValues: true);
        // What a run keeps (the cache, a setting) and says (the log) stays in the test: nothing of the shop's changes.
        /** @var array<string, mixed> $kept */
        $kept = [];
        // Counted as the shop counts them (a query each), and kept as the shop keeps them: as JSON, so what is
        // read back is a copy, money still money, and what JSON cannot hold is refused when it is set.
        $stored = static fn(mixed $value): mixed => json_decode((string) json_encode(HostRules::cacheValue($value)), true);
        $fakes[] = new HostFunction('cache.get', static function (Context $c, mixed $key) use (&$kept): mixed {
            return Ops::unpack($kept[HostRules::cacheKey($key)] ?? null);
        }, 1, 1, '', null, HostFunction::QUERY, writes: false);
        $fakes[] = new HostFunction('cache.set', static function (Context $c, mixed $key, mixed $value, mixed $seconds) use (&$kept, $stored): null {
            $packed = $stored($value);
            HostRules::cacheSeconds($seconds);
            $kept[HostRules::cacheKey($key)] = $packed;

            return null;
        }, 3, 3, '', null, HostFunction::QUERY, writes: true, takesValues: true);
        $fakes[] = new HostFunction('cache.forget', static function (Context $c, mixed $key) use (&$kept): null {
            unset($kept[HostRules::cacheKey($key)]);

            return null;
        }, 1, 1, '', null, HostFunction::QUERY, writes: true);
        $fakes[] = new HostFunction('cache.remember', static function (Context $c, mixed $key, mixed $seconds, mixed $make) use (&$kept, $stored): mixed {
            $name = HostRules::cacheKey($key);
            HostRules::cacheSeconds($seconds);
            if (isset($kept[$name])) {
                return Ops::unpack($kept[$name]);
            }
            $value = Ops::invoke($make, []);
            if ($value !== null) {
                $kept[$name] = $stored($value);

                return Ops::unpack($kept[$name]);
            }

            return $value;
        }, 3, 3, '', null, HostFunction::QUERY, writes: true);
        $fakes[] = new HostFunction('settings.set', static function (Context $c, mixed $key, mixed $value) use ($declaredSettings): null {
            if (!\in_array(Ops::text($key), $declaredSettings, true)) {
                throw new ScriptError(\sprintf('"%s" is not a setting the extension declares: add it to its settings { … }.', Ops::text($key)));
            }
            $c->settingChanged(Ops::text($key), $value === null ? null : (\is_bool($value) ? $value : Ops::text($value)));

            return null;
        }, 2, 2, '', writes: true);
        foreach (['info', 'warn', 'error'] as $level) {
            $fakes[] = new HostFunction('log.' . $level, static function (Context $c, mixed $message, mixed $data = null) use ($level): null {
                $c->logged($level, mb_strimwidth(Ops::text($message) . ($data === null ? '' : ' ' . Ops::json($data)), 0, 500, '…'));

                return null;
            }, 1, 2, '', writes: false, takesValues: true);
        }
        $fakes[] = new HostFunction('jobs.cancel', static function (Context $c, mixed $id) use (&$jobs): bool {
            foreach ($jobs as $index => $job) {
                if ($job['name'] . ':' . ($job['key'] ?? (string) ($index + 1)) === Ops::text($id)) {
                    unset($jobs[$index]);
                    $jobs = array_values($jobs);

                    return true;
                }
            }

            return false;
        }, 1, 1, '', writes: true);
        $moment = $props['now'] ?? $example?->now;
        if ($moment !== null) {
            try {
                // In the shop's timezone unless it names its own, as time.parse reads a moment; "" is no moment.
                $now = TimeFunctions::momentIn(Ops::text($moment), $this->clock->now()->getTimezone());
                $standsAt = $now;
            } catch (ScriptError) {
                return new TestResult($name, false, \sprintf('"%s" is not a moment the test can stand at', Ops::text($moment)), null, [], [], []);
            }
            array_push($fakes, ...new TimeFunctions(new readonly class ($now) implements ClockInterface {
                public function __construct(private \DateTimeImmutable $now) {}

                public function now(): \DateTimeImmutable
                {
                    return $this->now;
                }
            })->functions());
        }
        $draws = $how->draws;
        if ($draws !== null) {
            $program = fn(): Program => $this->scripts->load($source, $scope, RunSetup::plain()->recordedBy($recorder))->program();
            $fakes[] = new HostFunction('views.show', static function (Context $c, mixed $kind, mixed $name, mixed $given = null) use ($program, $draws): array {
                // In this test's own run: what the view's handler asks is answered as the test's own calls are, and counted with them.
                return $draws(new CompiledScript($program(), $c), ...self::view(Ops::text($kind), Ops::text($name), $given));
            }, 2, 3, '', writes: false);
        }
        $settings = $grant->settings;
        foreach ($written('settings') + ($example->settings ?? []) as $key => $value) {
            if (\is_string($value) || \is_bool($value)) {
                $settings[(string) $key] = $value;
            } elseif ($value !== null) {
                $settings[(string) $key] = Ops::text($value);
            }
        }
        $testGrant = new Grant($grant->extension, $grant->permissions, $grant->hosts, $settings, keeps: $grant->keeps);
        $host = $this->scripts->catalog()->with($fakes);
        $script = $this->scripts->load($source, $scope, RunSetup::granted($testGrant)->calling($narrow === null ? $host : $narrow($host))->recordedBy($recorder));
        $context = $script->context();
        if ($standsAt !== null) {
            // What counts from now outside time.* (a job's `at`, a search's "yesterday") counts from the test's now.
            $context->standAt($standsAt);
        }
        try {
            $body($script);
            $outcome = [true, null, null];
        } catch (ScriptFailure $e) {
            $line = \is_array($e->data) && \is_int($e->data['line'] ?? null) ? $e->data['line'] : null;
            $outcome = [false, $e->kind === ScriptFailure::ASSERTION ? $e->getMessage() : \sprintf('Failed with %s: %s', $e->kind, $e->getMessage()), $line];
        } catch (ScriptError $e) {
            $outcome = [false, $e->getMessage(), null];
        } catch (BudgetExceeded $e) {
            $outcome = [false, 'Stopped: ' . $e->getMessage(), null];
        } catch (\Throwable $e) {
            $outcome = [false, 'The host broke: ' . $e->getMessage(), null];
        }
        $stack = !$outcome[0] ? $context->stack() : [];
        // An error without a line of its own is where the run was when it failed.
        $line = $outcome[2] ?? ($stack[0]['line'] ?? null);
        if (!$outcome[0] && $recorder !== null) {
            $recorder->failed((string) $outcome[1], $line ?? 0, \count($stack));
        }

        return new TestResult($name, $outcome[0], $outcome[1], $line, $http, $jobs, $context->used(), $effects, $stack, $recorder, $mocked, $answers->unused());
    }

    /**
     * What views.show is asked to draw: the view, what it is given, and for a product block the mockup it shows.
     *
     * @return array{string, string, array<array-key, mixed>, ?int}
     */
    private static function view(string $kind, string $name, mixed $given): array
    {
        $takes = Example::VIEWS[$kind] ?? throw new ScriptError(\sprintf('views.show draws one of %s, not "%s".', implode(', ', array_keys(Example::VIEWS)), mb_strimwidth($kind, 0, 40, '…')));
        $given = Ops::argument($given) ?? [];
        $allowed = $kind === 'product_block' ? [$takes, 'product'] : [$takes];
        if (!\is_array($given) || array_diff(array_keys($given), $allowed) !== []) {
            throw new ScriptError(\sprintf('views.show gives a %s { %s: … }.', $kind, implode(': …, ', $allowed)));
        }
        $with = Ops::argument($given[$takes] ?? null) ?? [];
        if (!\is_array($with)) {
            throw new ScriptError(\sprintf('views.show: %s is %s.', $takes, $takes === 'arguments' ? 'a list' : 'a map'));
        }

        return [$kind, $name, $with, isset($given['product']) ? Ops::integer($given['product']) : null];
    }

    /**
     * The reads the test answers itself, from its `shop` map (the shop's, the extension's records, any namespace's): `"shop.customers.find": { … }` for any call,
     * `'shop.customers.find(2)': { … }` for a call of those arguments (written as JSON), the latter first. A mocked
     * function asked what the map does not answer fails the test, saying what key to add; functions the map does
     * not name are the real shop's. Only reads are mocked: what writes stays real, inside the test's rollback.
     *
     * @param array<array-key, mixed>                              $map
     * @param list<array{function: string, arguments: list<mixed>}> $mocked
     *
     * @return list<HostFunction>
     *
     * @throws ScriptError for a key that is not one of the shop's reads, or arguments not written as JSON
     */
    private function mocks(array $map, array &$mocked): array
    {
        /** @var array<string, array{any: bool, answer: mixed, calls: array<string, mixed>, function: HostFunction}> $answers */
        $answers = [];
        foreach ($map as $key => $answer) {
            $key = trim((string) $key);
            if (preg_match('/^([a-z_][a-z0-9_.]*)(?:\((.*)\))?$/s', $key, $match) !== 1) {
                throw new ScriptError(\sprintf('The test\'s shop map has "%s": a key is a function, or a function and its arguments written as JSON: \'shop.customers.find(2)\'.', $key));
            }
            $function = $this->scripts->catalog()->resolve($match[1])[0] ?? null;
            if ($function === null || !self::mockable($function)) {
                throw new ScriptError(\sprintf('The test\'s shop map names %s, which is not a read the map can answer: it answers functions that read the shop or the extension\'s records (shop.*, objects.<type>.find, fields.get, …); what writes stays real, and http, now and settings have maps of their own.', $match[1]));
            }
            $named = $match[1];
            $answers[$named] ??= ['any' => false, 'answer' => null, 'calls' => [], 'function' => $function];
            if (!isset($match[2])) {
                $answers[$named]['any'] = true;
                $answers[$named]['answer'] = $answer;
                continue;
            }
            $arguments = json_decode('[' . $match[2] . ']', true);
            if (!\is_array($arguments)) {
                throw new ScriptError(\sprintf('The test\'s shop map has "%s": its arguments are written as JSON, as in \'shop.products.search({"sku": "MUG-1"})\'.', $key));
            }
            $answers[$named]['calls'][self::arguments($arguments)] = $answer;
        }
        $mocks = [];
        foreach ($answers as $name => $known) {
            $function = $known['function'];
            $mocks[] = new HostFunction($name, static function (Context $c, mixed ...$arguments) use ($name, $known, &$mocked): mixed {
                $plain = array_map(Ops::plain(...), array_values($arguments));
                $mocked[] = ['function' => $name, 'arguments' => $plain];
                $written = self::arguments($plain);
                if (\array_key_exists($written, $known['calls'])) {
                    return self::revived($known['calls'][$written]);
                }
                if ($known['any']) {
                    return self::revived($known['answer']);
                }
                $call = $name . '(' . substr($written, 1, -1) . ')';

                throw new ScriptError(\sprintf('The test\'s shop map has no answer for %s: add \'%s\': … to it, or "%s": … for any call', $call, $call, $name));
            }, $function->leastArguments, $function->mostArguments, $function->summary, $function->needs, $function->counts, writes: false);
        }

        return $mocks;
    }

    /**
     * A function a test's map may answer: one that reads, past the script itself (the shop, the extension's records,
     * a namespace an add-on gives); not the language's own helpers, nor what a test answers otherwise (http, time,
     * settings, jobs, the cache, the log).
     */
    private static function mockable(HostFunction $function): bool
    {
        if ($function->writes !== false || \in_array($function->name, self::RECORDED, true)) {
            return false;
        }
        foreach (['http.', 'time.', 'settings.', 'jobs.', 'cache.', 'log.'] as $own) {
            if (str_starts_with($function->name, $own)) {
                return false;
            }
        }

        return $function->needs !== null || $function->counts === HostFunction::QUERY;
    }

    /** @param array<mixed> $arguments */
    private static function arguments(array $arguments): string
    {
        return (string) json_encode(array_values($arguments), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
    }

    /** A declared answer as the script gets the shop's: money("9.00") written in the declaration is money. */
    private static function revived(mixed $value): mixed
    {
        if (!\is_array($value)) {
            return $value;
        }
        if (\count($value) === 1 && \is_string($value[Compiler::MONEY] ?? null)) {
            return Money::of($value[Compiler::MONEY]);
        }

        return array_map(self::revived(...), $value);
    }

    /**
     * What stands in for the shop's functions, so that a test reaches nothing of the shop's (design 93): each as it says
     * it works in tests, on what the test itself made. One that takes a permission and says nothing of tests is refused:
     * what a test may do is a list of what is allowed. What changes something is recorded into $effects.
     *
     * A function that makes what a test needs asks no permission here; outside a test's body the static check asks it.
     *
     * @param array<string, HostFunction>                             $functions
     * @param list<array{function: string, arguments: list<mixed>}> $effects
     *
     * @return list<HostFunction>
     */
    private static function doubles(array $functions, array &$effects): array
    {
        $doubles = [];
        foreach ($functions as $function) {
            $inTests = $function->madeInTests ?? $function->inTests;
            if ($inTests === null && $function->needs === null && $function->counts !== HostFunction::EMAIL) {
                continue;
            }
            $name = $function->name;
            $reads = $function->writes === false;
            $doubles[] = new HostFunction($name, static function (Context $c, mixed ...$arguments) use ($inTests, $name, $reads, &$effects): mixed {
                if ($inTests === null) {
                    throw new ScriptError(\sprintf($reads ? '%1$s reads the shop, which a test does not: give what it answers in the test\'s shop map, "%1$s": …' : '%s does not run in tests', $name));
                }
                if (!$reads) {
                    $effects[] = ['function' => $name, 'arguments' => array_map(Ops::plain(...), array_values($arguments))];
                }

                return $inTests($c, ...$arguments);
            }, $function->leastArguments, $function->mostArguments, $function->summary, $function->madeInTests === null ? $function->needs : null, $function->counts, $inTests, $function->writes, $function->madeInTests, $function->takesValues);
        }

        return $doubles;
    }
}
