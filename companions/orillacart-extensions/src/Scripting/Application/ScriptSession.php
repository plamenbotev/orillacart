<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Application;

use OrillaCartExtensions\Scripting\Application\Dto\Finding;
use OrillaCartExtensions\Scripting\Application\Dto\RunSetup;
use OrillaCartExtensions\Scripting\Domain\Ast\LetStmt;
use OrillaCartExtensions\Scripting\Domain\EmptyMap;
use OrillaCartExtensions\Scripting\Domain\Ops;
use OrillaCartExtensions\Scripting\Domain\Parser;
use OrillaCartExtensions\Scripting\Domain\ScriptError;
use OrillaCartExtensions\Scripting\Domain\SyntaxError;

/**
 * Script lines typed one at a time, as at a prompt (design 80): each runs as a console run does, compiled with the
 * extension's files when there is one and within the run's budget, and what it declares is there for the next
 * line. A line that works a value out answers that value; `let x = …` keeps x; `fn name(…) { … }` keeps the
 * function. A line is wrapped in a function of its own, given the variables kept so far and giving back the ones
 * it leaves, so every line is a run like any other: the same sandbox, the same permissions, the same limits.
 */
final class ScriptSession
{
    /** The function a line runs in, and the name it is handed the kept variables under. */
    private const string LINE = 'shell__line';
    private const string KEPT = 'shell__kept';

    /** @var array<string, mixed> the variables kept so far, by name */
    private array $variables = [];
    /** @var array<string, string> the functions declared at the prompt, by name: their source */
    private array $functions = [];

    /**
     * @param string $scope what the lines' classes are for: `shell`, or the extension's slug
     * @param string $files the extension's files joined, whose functions and declarations the lines may use
     */
    public function __construct(
        private readonly Scripts $scripts,
        private readonly RunSetup $setup,
        private readonly string $scope = 'shell',
        private readonly string $files = '',
    ) {}

    /**
     * Runs one line: what it works out (null for a statement), as the script has it.
     *
     * @throws ScriptError a line that does not compile, with what is wrong with it
     */
    public function run(string $line): mixed
    {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) {
            return null;
        }
        if (preg_match('/^fn\s+([a-z_][a-z0-9_]*)\s*\(/i', $line, $named) === 1) {
            $this->compiled($this->source($this->functions + [$named[1] => $line], 'return null', []));
            $this->functions[$named[1]] = $line;

            return null;
        }
        $known = array_keys($this->variables);
        // A value worked out is the line's answer; a statement answers nothing.
        $asValue = $this->source($this->functions, 'return { value: (' . $line . "\n), kept: " . self::map($known) . ' }', $known);
        if ($this->scripts->compile($asValue, $this->scope)->ok()) {
            return $this->ran($asValue);
        }
        $kept = [...$known, ...array_diff($this->declared($line), $known)];
        try {
            $asStatement = $this->compiled($this->source($this->functions, $line . "\nreturn { value: null, kept: " . self::map($kept) . ' }', $known));
        } catch (ScriptError $e) {
            // A value that does not work out says why as a value, not as a statement that does nothing.
            if (str_contains($e->getMessage(), 'works a value out')) {
                $this->compiled($asValue);
            }

            throw $e;
        }

        return $this->ran($asStatement);
    }

    /**
     * The names a line may use here, to complete: the variables and functions kept, the extension's functions,
     * the host's functions, the filters and the keywords.
     *
     * @return list<string>
     */
    public function names(): array
    {
        preg_match_all('/^fn\s+([a-z_][a-z0-9_]*)/mi', $this->files, $files);

        return array_values(array_unique([
            ...array_keys($this->variables),
            ...array_keys($this->functions),
            ...$files[1],
            ...array_keys($this->scripts->catalog()->all()),
            ...Ops::FILTERS,
            ...Parser::KEYWORDS,
        ]));
    }

    /** @return array<string, mixed> the variables kept so far */
    public function variables(): array
    {
        return $this->variables;
    }

    /** Forgets every variable and function the prompt made. */
    public function reset(): void
    {
        $this->variables = [];
        $this->functions = [];
    }

    private function ran(string $source): mixed
    {
        $script = $this->scripts->load($source, $this->scope, $this->setup);
        $answer = Ops::iterable($script->run('fn_' . self::LINE, $this->variables === [] ? EmptyMap::value() : $this->variables));
        $kept = $answer['kept'] ?? [];
        $this->variables = $kept instanceof EmptyMap ? [] : array_filter(Ops::iterable($kept), \is_string(...), \ARRAY_FILTER_USE_KEY);

        return $answer['value'] ?? null;
    }

    /** The source, refused with what is wrong with the line when it does not compile. */
    private function compiled(string $source): string
    {
        $compiled = $this->scripts->compile($source, $this->scope);
        if (!$compiled->ok()) {
            $lineAt = substr_count($this->files, "\n") + 1;
            throw new ScriptError(implode("\n", array_map(static fn(Finding $finding): string => $finding->line > $lineAt ? $finding->message : (string) $finding, $compiled->findings)));
        }

        return $source;
    }

    /**
     * The program a line runs in: the extension's files, the prompt's functions, and the line in a function that
     * is handed the kept variables.
     *
     * @param array<string, string> $functions
     * @param list<string>          $known     the variables kept so far, declared again from what it is handed
     */
    private function source(array $functions, string $body, array $known): string
    {
        $lets = implode('', array_map(static fn(string $name): string => \sprintf("let %s = %s.%s\n", $name, self::KEPT, $name), $known));

        return $this->files . "\n" . implode("\n", $functions) . "\n"
            . 'fn ' . self::LINE . '(' . self::KEPT . ") {\n" . $lets . $body . "\n}\n";
    }

    /**
     * The variables a line declares at its top: what it keeps for the next.
     *
     * @return list<string>
     */
    private function declared(string $line): array
    {
        try {
            $program = Parser::parse('fn ' . self::LINE . "() {\n" . $line . "\n}\n");
        } catch (SyntaxError $e) {
            throw new ScriptError((string) preg_replace('/ \(line \d+, column \d+\)$/', '', $e->getMessage()));
        }
        $body = $program->declarations[0]->handler->body ?? [];

        return array_values(array_map(static fn(LetStmt $let): string => $let->name, array_filter($body, static fn(object $statement): bool => $statement instanceof LetStmt)));
    }

    /** @param list<string> $names */
    private static function map(array $names): string
    {
        return $names === [] ? '{}' : '{ ' . implode(', ', array_map(static fn(string $name): string => $name . ': ' . $name, $names)) . ' }';
    }
}
