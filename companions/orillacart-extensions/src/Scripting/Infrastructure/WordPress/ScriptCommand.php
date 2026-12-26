<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Infrastructure\WordPress;

use OrillaCartExtensions\Platform\WordPress\TerminalText;
use OrillaCartExtensions\Scripting\Application\CompiledScript;
use OrillaCartExtensions\Scripting\Application\Scripts;
use OrillaCartExtensions\Scripting\Application\ScriptTests;
use OrillaCartExtensions\Scripting\Application\TestIsolation;
use OrillaCartExtensions\Scripting\Domain\BudgetExceeded;
use OrillaCartExtensions\Scripting\Domain\Catchable;
use OrillaCartExtensions\Scripting\Domain\LimitReached;
use OrillaCartExtensions\Scripting\Domain\Ops;

/**
 * `wp orillacart script check <file>`: the static check's findings. `wp orillacart script run <file> <function>
 * [--input=<json>]`: compiles the file, runs one of its top-level functions with the JSON's items as arguments,
 * and prints what it returned and what the run used. `wp orillacart script test <file> [--grant=<permissions>]`:
 * runs the file's own `test` declarations, each undone after it as on the Extensions screen. `wp orillacart script functions`: the host's catalogue.
 */
final readonly class ScriptCommand
{
    public function __construct(private Scripts $scripts, private ScriptTests $tests, private TestIsolation $isolation) {}

    /**
     * @param list<string>          $args
     * @param array<string, string> $options
     */
    public function check(array $args, array $options): void
    {
        $source = $this->read($args[0] ?? '');
        $compiled = $this->scripts->compile($source, 'cli');
        foreach ($compiled->findings as $finding) {
            \WP_CLI::warning(TerminalText::of((string) $finding));
        }
        if ($compiled->ok()) {
            \WP_CLI::success('The script compiles.');
        } else {
            \WP_CLI::error(\sprintf('%d finding%s.', \count($compiled->findings), \count($compiled->findings) === 1 ? '' : 's'));
        }
    }

    /**
     * @param list<string>          $args
     * @param array<string, string> $options
     */
    public function run(array $args, array $options): void
    {
        $source = $this->read($args[0] ?? '');
        $function = $args[1] ?? '';
        if ($function === '') {
            \WP_CLI::error('Name the function to run: wp orillacart script run <file> <function>');
        }
        $input = json_decode($options['input'] ?? '[]', true);
        if (!\is_array($input)) {
            \WP_CLI::error('--input takes a JSON list of arguments.');
        }
        $permissions = array_values(array_filter(explode(',', $options['grant'] ?? ''), static fn(string $permission): bool => $permission !== ''));
        try {
            $script = $this->withFunction($source, $function, $permissions);
        } catch (\InvalidArgumentException $e) {
            \WP_CLI::error(TerminalText::of($e->getMessage()));
        }
        if ($script === null) {
            \WP_CLI::error(\sprintf('The script has no top-level function "%s".', $function));
        }
        try {
            $result = $script->run('fn_' . $function, ...array_values($input));
            \WP_CLI::log(TerminalText::of((string) json_encode(Ops::plain($result), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)));
        } catch (Catchable $e) {
            \WP_CLI::warning(\sprintf('The script failed: %s', (string) json_encode($e->value(), JSON_UNESCAPED_SLASHES)));
        } catch (LimitReached $e) {
            // A limit the shop holds across runs: unavailable for a while, as the web and the console say it.
            \WP_CLI::warning(\sprintf('The script failed: %s', (string) json_encode($e->value(), JSON_UNESCAPED_SLASHES)));
        } catch (BudgetExceeded $e) {
            \WP_CLI::warning('The script was stopped: ' . TerminalText::of($e->getMessage()));
        }
        \WP_CLI::log('Used: ' . (string) json_encode($script->context()->used()));
    }

    /**
     * The file's script with the permissions given; null when it has no such top-level function.
     *
     * @param list<string> $permissions
     *
     * @throws \InvalidArgumentException when the file does not compile
     */
    public function withFunction(string $source, string $function, array $permissions): ?CompiledScript
    {
        $script = $this->scripts->load($source, 'cli', \OrillaCartExtensions\Scripting\Application\Dto\RunSetup::granted(new \OrillaCartExtensions\Scripting\Application\Dto\Grant('cli', $permissions)));

        return $script->program()->arity('fn_' . $function) === null ? null : $script;
    }

    /**
     * @param list<string>          $args
     * @param array<string, string> $options
     */
    public function test(array $args, array $options): void
    {
        $source = $this->read($args[0] ?? '');
        $permissions = array_values(array_filter(explode(',', $options['grant'] ?? ''), static fn(string $permission): bool => $permission !== ''));
        try {
            $results = $this->results($source, $permissions);
        } catch (\InvalidArgumentException $e) {
            \WP_CLI::error(TerminalText::of($e->getMessage()));
        }
        if ($results === []) {
            \WP_CLI::warning('The script declares no tests: add `test "name" { } fn() { assert … }`.');

            return;
        }
        $failed = 0;
        foreach ($results as $result) {
            if ($result->ok) {
                \WP_CLI::log(\sprintf('  ok   %s', TerminalText::of($result->name)));
            } else {
                ++$failed;
                \WP_CLI::log(\sprintf('  FAIL %s: %s%s', TerminalText::of($result->name), TerminalText::of($result->message ?? ''), $result->line === null ? '' : \sprintf(' (line %d)', $result->line)));
            }
        }
        if ($failed > 0) {
            \WP_CLI::error(\sprintf('%d of %d tests failed.', $failed, \count($results)));
        }
        \WP_CLI::success(\sprintf('%d test%s passed.', \count($results), \count($results) === 1 ? '' : 's'));
    }

    /**
     * The file's tests, run with the permissions given; what each made in the shop is undone after it.
     *
     * @param list<string> $permissions
     *
     * @return list<\OrillaCartExtensions\Scripting\Application\Dto\TestResult>
     */
    public function results(string $source, array $permissions): array
    {
        return $this->tests->run($source, 'cli', new \OrillaCartExtensions\Scripting\Application\Dto\Grant('cli', $permissions), \OrillaCartExtensions\Scripting\Application\Dto\TestRun::isolated($this->isolation->forARun()));
    }

    /**
     * @param list<string>          $args
     * @param array<string, string> $options
     */
    public function functions(array $args, array $options): void
    {
        foreach ($this->scripts->catalog()->all() as $function) {
            \WP_CLI::log(\sprintf('%s%s', $function->summary, $function->needs === null ? '' : \sprintf('  [needs %s]', $function->needs)));
        }
    }

    private function read(string $path): string
    {
        if ($path === '' || !is_file($path)) {
            \WP_CLI::error('Give the path of a script file.');
        }

        return (string) file_get_contents($path);
    }
}
