<?php

declare(strict_types=1);

namespace OrillaCart\Platform\Shell;

use OrillaCart\Scripting\Application\ScriptSession;
use OrillaCart\Scripting\Domain\Ops;
use Psy\Command\Command;
use Psy\CommandArgumentCompletionAware;
use Psy\Completion\AnalysisResult;
use Psy\Input\CodeArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * `ocs <line>` at the shell's prompt: one line of the script language, run in the session (design 80). Without a
 * line, the variables the session keeps. Tab completes the session's names, the host's functions, the filters and
 * the keywords.
 */
final class ScriptLineCommand extends Command implements CommandArgumentCompletionAware
{
    public function __construct(private readonly ScriptSession $session)
    {
        parent::__construct();
    }

    public function supportsArgumentCompletion(AnalysisResult $analysis): bool
    {
        return true;
    }

    public function getArgumentCompletions(AnalysisResult $analysis): array
    {
        $word = preg_match('/([a-z_][a-z0-9_.]*)$/i', $analysis->input, $found) === 1 ? $found[1] : '';

        return array_values(array_filter($this->session->names(), static fn(string $name): bool => str_starts_with($name, $word)));
    }

    protected function configure(): void
    {
        $this
            ->setName('ocs')
            ->setDefinition([new CodeArgument('code', CodeArgument::OPTIONAL, 'A line of OrillaScript.')])
            ->setDescription('Run a line of OrillaScript; without one, show the variables kept.')
            ->setHelp(<<<'HELP'
                Runs one line of OrillaScript, as an extension's console does: in its sandbox, within its budget, with
                the extension's functions and permissions when the shell was started with --extension.

                What a line declares is kept for the next: let x = …, and fn name(…) { … }.

                e.g.
                <return>>>> ocs let total = money("9.90") * 3</return>
                <return>>>> ocs total|amount</return>
                <return>>>> ocs shop.orders.find({ status: "processing" })|length</return>
                <return>>>> ocs</return>  (the variables kept)
                HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $code = $input->getArgument('code');
        $shell = $this->getShell();
        if (!\is_string($code) || trim($code) === '') {
            $shell->writeReturnValue(Ops::plain($this->session->variables()));

            return 0;
        }
        $value = $this->session->run($code);
        // A statement (let, an assignment, a function declared) answers nothing to show.
        if ($value !== null) {
            $shell->writeReturnValue(Ops::plain($value));
        }

        return 0;
    }
}
