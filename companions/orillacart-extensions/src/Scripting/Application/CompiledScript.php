<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Application;

use OrillaCartExtensions\Scripting\Domain\BudgetExceeded;
use OrillaCartExtensions\Scripting\Domain\Ops;
use OrillaCartExtensions\Scripting\Domain\ScriptError;
use OrillaCartExtensions\Scripting\Domain\ScriptFailure;

/**
 * A package ready to run: its prepared program (design 82) with a context that holds the run's budget and host.
 */
final readonly class CompiledScript
{
    public function __construct(private Program $program, private Context $c) {}

    /**
     * The declarations as data (Program::manifest()).
     *
     * @return list<array{kind: string, words: list<string>, name: ?string, props: array<string, mixed>, functions: array<string, string>, nested: list<array<string, mixed>>, handler: ?string}>
     */
    public function manifest(): array
    {
        return $this->program->manifest();
    }

    public function program(): Program
    {
        return $this->program;
    }

    /** The run's context: what it used, where it stopped. */
    public function context(): Context
    {
        return $this->c;
    }

    /**
     * Calls one of the program's functions, by the name the manifest gives it, with the script's arguments.
     *
     * @throws ScriptError    when the arguments are too few or too many for the function: a failure of the script's,
     *                        not of the host's, so a caller sees it as any other
     * @throws ScriptFailure  when the script fails or an assertion does not hold
     * @throws BudgetExceeded when the script runs past its budget
     */
    public function run(string $method, mixed ...$args): mixed
    {
        [$least, $most] = $this->program->arity($method) ?? throw new ScriptError(\sprintf('The script has no function "%s"', $method));
        // The currency of what the shop hands a handler (a cart, a shipment, a session): what it answers is in it.
        foreach ($args as $arg) {
            if (\is_array($arg) && \is_string($arg['currency'] ?? null) && $arg['currency'] !== '') {
                $this->c->runsIn($arg['currency']);
                break;
            }
        }
        $given = \count($args);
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
            return Ops::argument($this->program->function($method)->call($this->c, array_values(array_map(static fn(mixed $arg): mixed => Ops::withCurrencies($arg), $args)), []));
        } finally {
            Ops::watched($was);
            Ops::held($held);
            Ops::timed($left);
        }
    }
}
