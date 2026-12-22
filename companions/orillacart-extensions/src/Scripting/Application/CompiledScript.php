<?php

declare(strict_types=1);

namespace OrillaCart\Scripting\Application;

use OrillaCart\Scripting\Domain\BudgetExceeded;
use OrillaCart\Scripting\Domain\Ops;
use OrillaCart\Scripting\Domain\ScriptError;
use OrillaCart\Scripting\Domain\ScriptFailure;

/**
 * What a compiled package is: a class whose static manifest holds its declarations as data, and whose methods
 * are its functions, each run with a context that holds the budget and the host.
 */
abstract class CompiledScript
{
    public function __construct(protected readonly Context $c) {}

    /**
     * The declarations as data: for each, kind, words, name, props (specs as `['$spec' => name, …options]`,
     * functions as their method names), functions by name, nested declarations, and the handler's method.
     *
     * @return list<array{kind: string, words: list<string>, name: ?string, props: array<string, mixed>, functions: array<string, string>, nested: list<array<string, mixed>>, handler: ?string}>
     */
    abstract public static function manifest(): array;

    /**
     * Calls one of the class's methods with the script's arguments.
     *
     * @throws ScriptError    when the arguments are too few or too many for the function: a failure of the script's,
     *                        not of the host's, so a caller sees it as any other
     * @throws ScriptFailure  when the script fails or an assertion does not hold
     * @throws BudgetExceeded when the script runs past its budget
     */
    public function run(string $method, mixed ...$args): mixed
    {
        $reflection = new \ReflectionMethod($this, $method);
        // The currency of what the shop hands a handler (a cart, a shipment, a session): what it answers is in it.
        foreach ($args as $arg) {
            if (\is_array($arg) && \is_string($arg['currency'] ?? null) && $arg['currency'] !== '') {
                $this->c->runsIn($arg['currency']);
                break;
            }
        }
        $given = \count($args);
        $least = $reflection->getNumberOfRequiredParameters();
        $most = $reflection->isVariadic() ? \PHP_INT_MAX : $reflection->getNumberOfParameters();
        // The shop gives a handler all it has (a gateway's start, the session and the settings); one that takes fewer
        // gets the first of them. The extension's own functions, called from the console, take what they name.
        if (!str_starts_with($method, 'fn_') && $given > $most) {
            $args = \array_slice($args, 0, $most);
            $given = $most;
        }
        if ($given < $least || $given > $most) {
            $name = str_starts_with($method, 'fn_') ? substr($method, 3) : 'the function';
            $expected = $least === $most ? \sprintf('%d argument%s', $least, $least === 1 ? '' : 's') : \sprintf('%d to %d arguments', $least, $most);

            throw new ScriptError(\sprintf('%s expects %s, %d given', $name, $expected, $given));
        }

        // A long walk through a value (comparing, copying) asks this run now and then whether it may go on.
        $was = Ops::watched($this->c->watch(...));
        $held = Ops::held($this->c->holding(...));
        $left = Ops::timed($this->c->secondsLeft(...));
        $this->c->handed(...$args);
        try {
            // What the shop hands a handler (a session, an order) says its amounts' currency.
            return Ops::argument($reflection->invoke($this, ...array_map(static fn(mixed $arg): mixed => Ops::withCurrencies($arg), $args)));
        } finally {
            Ops::watched($was);
            Ops::held($held);
            Ops::timed($left);
        }
    }
}
