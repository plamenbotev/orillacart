<?php

declare(strict_types=1);

namespace OrillaCart\Assistant\Application;

use OrillaCart\Assistant\Application\Dto\Caller;
use OrillaCart\Assistant\Application\Dto\ToolDefinition;
use OrillaCart\Assistant\Application\Dto\ToolOutcome;
use OrillaCart\Shared\Domain\Contract;
use OrillaCart\Shared\Http\HttpException;
use OrillaCart\Shared\Http\Routing\Tool;
use OrillaCart\Shared\Http\Security\Authorization;
use OrillaCart\Shared\Http\Security\RouteAccess;

/**
 * The tools a caller is offered, from every source, sorted by name so clients can cache the list; and calling one.
 * A read-only key is offered only the tools that read, and nobody is offered a tool whose capability they lack, nor
 * shown a view in its answer whose right they lack.
 */
final readonly class AssistantTools
{
    public function __construct(
        private ToolSources $sources,
        private Authorization $authorization,
        private CallDescriptions $descriptions,
    ) {}

    /**
     * Every tool there is, whoever asks: what the owner chooses from.
     *
     * @return list<ToolDefinition>
     */
    public function all(): array
    {
        $tools = [];
        foreach ($this->sources->all() as $source) {
            foreach ($source->tools() as $tool) {
                $tools[$tool->name] ??= $tool;
            }
        }
        ksort($tools);

        return array_values($tools);
    }

    /**
     * Names two sources both give a tool: the first source's wins, so the second's is never offered.
     *
     * @return list<string>
     */
    public function duplicates(): array
    {
        $seen = [];
        $twice = [];
        foreach ($this->sources->all() as $source) {
            foreach ($source->tools() as $tool) {
                if (isset($seen[$tool->name])) {
                    $twice[$tool->name] = true;
                }
                $seen[$tool->name] = true;
            }
        }

        return array_keys($twice);
    }

    /** The tool of that name the caller is offered, if there is one. */
    public function find(string $name, Caller $caller): ?ToolDefinition
    {
        foreach ($this->sources->all() as $source) {
            foreach ($source->tools() as $tool) {
                if ($tool->name === $name) {
                    return $this->offers($tool, $caller) ? $tool : null;
                }
            }
        }

        return null;
    }

    /** @return list<ToolDefinition> */
    public function offered(Caller $caller): array
    {
        $tools = [];
        foreach ($this->sources->all() as $source) {
            foreach ($source->tools() as $tool) {
                if ($this->offers($tool, $caller) && !isset($tools[$tool->name])) {
                    $tools[$tool->name] = $tool;
                }
            }
        }
        ksort($tools);

        return array_values($tools);
    }

    /**
     * Runs the tool, or answers null when the caller is offered none of that name.
     *
     * @param array<string, mixed> $arguments
     */
    public function call(string $name, array $arguments, Caller $caller): ?ToolOutcome
    {
        foreach ($this->sources->all() as $source) {
            foreach ($source->tools() as $tool) {
                if ($tool->name === $name) {
                    return $this->offers($tool, $caller) ? $this->shown($tool, $source->run($tool, $arguments, $caller)) : null;
                }
            }
        }

        return null;
    }

    /**
     * Whether a call needs the owner's yes first: its risk is one the key's owner wants to be asked about, and
     * they did not let the key run the tool unasked for a while.
     */
    public function asksFirst(ToolDefinition $tool, Caller $caller): bool
    {
        return $caller->choices->asksBefore($tool->risk) && !$caller->allows($tool);
    }

    /**
     * Whether a call sends the shop to a web address the assistant names: the address itself can carry what the
     * assistant read here to whoever runs it, so it waits for the owner whatever the tool, whenever they want to be
     * asked about any risk.
     *
     * @param array<string, mixed> $arguments
     */
    public function reachesOut(array $arguments, Caller $caller): bool
    {
        return \is_string($arguments['file_url'] ?? null) && $caller->choices->asksBefore(Tool::CODE);
    }

    /**
     * What the call would do, in words, for the owner's yes; null when no description knows the tool, or when
     * what one would tell needs a right the caller lacks (#[Shows]): the words go back to the caller too, and a
     * call under one right is not told the records of another, as its answer is not (shown()). The call is then
     * asked about as the tool and what the caller sent.
     *
     * @param array<string, mixed> $arguments
     */
    public function describe(ToolDefinition $tool, array $arguments, Caller $caller): ?string
    {
        try {
            foreach ($this->descriptions->all() as $description) {
                $described = $description->describe($tool, $arguments, $caller);
                if ($described !== null) {
                    return $described;
                }
            }
        } catch (NotShownToCaller) {
            return null;
        }

        return null;
    }

    /**
     * The outcome, if the caller may see every view in it (#[Shows]), its answer and a refusal's details alike, by the
     * rule a REST answer is held to (RouteAccess, PLAN 1174): whichever way the tool is reached, the MCP server or
     * WordPress's abilities, and whichever source answers. A tool that runs a route was held to it by the HTTP kernel
     * already; the others' answers are held here, so a tool under one right cannot hand out records of another.
     */
    private function shown(ToolDefinition $tool, ToolOutcome $outcome): ToolOutcome
    {
        if (new RouteAccess($this->authorization)->mayShow($outcome->data)) {
            return $outcome;
        }
        // A tool that changed something and then shows what its right does not cover is made wrong: it should have
        // refused before the change. A refusal changed nothing.
        Contract::holds($outcome->isError() || $tool->readOnly, \sprintf('The tool %s changed something, then answered with a view its right does not cover; check the right before the change.', $tool->name));

        return ToolOutcome::refused(HttpException::missingRight()->getMessage());
    }

    private function offers(ToolDefinition $tool, Caller $caller): bool
    {
        return (!$caller->readOnly || $tool->readOnly) && $caller->choices->offers($tool) && $this->authorization->isGranted($tool->capability);
    }
}
