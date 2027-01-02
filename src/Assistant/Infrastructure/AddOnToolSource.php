<?php

declare(strict_types=1);

namespace OrillaCart\Assistant\Infrastructure;

use OrillaCart\Assistant\Application\Dto\Caller;
use OrillaCart\Assistant\Application\Dto\ToolDefinition;
use OrillaCart\Assistant\Application\Dto\ToolOutcome;
use OrillaCart\Assistant\Application\TakenToolNames;
use OrillaCart\Assistant\Application\ToolSource;
use OrillaCart\Extension\Assistant\AssistantTool;
use OrillaCart\Extension\Assistant\ToolCall;
use OrillaCart\Extension\Assistant\ToolRefused;
use OrillaCart\Shared\Extension\InstalledExtensions;
use OrillaCart\Shared\Http\Routing\Tool;
use OrillaCart\Shared\Security\Capability;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * Add-ons' tools (extension API 15), under each add-on's name. One whose name or schema is not well formed, whose
 * name does not start with its add-on's prefix ("Parcel Co": parcelco_ or parcel_co_), that takes the name of
 * any other tool (the routes', WordPress's, the setup's, the finder's), or whose capability is not a staff right
 * (Capability::isStaff(), as a route's tool) is left out and logged. A call that changes something is written into the
 * change log as the assistant's, as a route's would be, and says so when it refused or failed (ToolCallLog). The tools are checked once per request.
 */
final class AddOnToolSource implements ToolSource
{
    /** @var list<ToolDefinition>|null */
    private ?array $definitions = null;

    /** @var array<string, true>|null the other sources' names */
    private ?array $taken = null;

    /**
     * @param iterable<ToolSource> $others every other source of tools
     */
    public function __construct(
        private readonly InstalledExtensions $extensions,
        #[AutowireIterator(ToolSource::TAG)]
        private readonly iterable $others,
        private readonly ToolCallLog $calls,
        private readonly LoggerInterface $logger,
    ) {}

    public function tools(): array
    {
        if ($this->definitions === null) {
            $this->definitions = [];
            foreach ($this->extensions->assistantTools() as $tool) {
                $definition = $this->definition($tool);
                if ($definition !== null) {
                    $this->definitions[] = $definition;
                }
            }
        }

        return $this->definitions;
    }

    public function run(ToolDefinition $tool, array $arguments, Caller $caller): ToolOutcome
    {
        $addOnTool = null;
        foreach ($this->extensions->assistantTools() as $candidate) {
            if ($candidate->name() === $tool->name) {
                $addOnTool = $candidate;
            }
        }
        if ($addOnTool === null) {
            return ToolOutcome::refused("The shop no longer has the tool {$tool->name}.");
        }

        return $this->calls->around($tool, $arguments, $caller, fn(): ToolOutcome => $this->answer($addOnTool, $arguments, $caller));
    }

    /**
     * @param array<string, mixed> $arguments
     */
    private function answer(AssistantTool $tool, array $arguments, Caller $caller): ToolOutcome
    {
        try {
            return ToolOutcome::done($tool->run($arguments, new ToolCall($caller->userId, $caller->keyName)));
        } catch (ToolRefused $e) {
            return ToolOutcome::refused($e->getMessage(), $e->details === [] ? null : $e->details);
        } catch (\Throwable $e) {
            $this->logger->error('The add-on tool {tool} failed: {message}', ['tool' => $tool->name(), 'message' => $e->getMessage(), 'exception' => $e]);

            return ToolOutcome::refused("The add-on's tool failed; the shop logged why (Shop → Status).");
        }
    }

    private function definition(AssistantTool $tool): ?ToolDefinition
    {
        $name = $tool->name();
        $problem = match (true) {
            preg_match('/^[a-z][a-z0-9_]{0,63}$/D', $name) !== 1 => 'its name is not lowercase letters, digits and underscores, up to 64',
            !self::prefixed($name, $tool->addOn()) => 'its name does not start with its add-on\'s prefix (' . implode(' or ', self::prefixes($tool->addOn())) . ')',
            isset($this->taken()[$name]) => 'the shop has a tool of that name',
            ($tool->inputSchema()['type'] ?? null) !== 'object' => 'its input schema is not an object schema',
            $tool->risk() !== null && $tool->risk() !== Tool::CODE && !\in_array($tool->risk(), Tool::RISKS, true) => 'its risk is not one of ' . implode(', ', Tool::RISKS),
            trim($tool->description()) === '' => 'it has no description',
            // As a route's tool (AddedTool): the assistant works for staff, so the right is one of the shop's.
            !Capability::isStaff($tool->capability()) => 'its capability is not one of the shop\'s staff rights, nor one an add-on brought',
            default => null,
        };
        if ($problem !== null) {
            $this->logger->error('The add-on tool "{tool}" ({class}) is left out: {problem}.', ['tool' => $name, 'class' => $tool::class, 'problem' => $problem]);

            return null;
        }

        return new ToolDefinition(
            $name,
            $tool->title(),
            $tool->description(),
            $tool->inputSchema(),
            $tool->readOnly(),
            !$tool->readOnly() && $tool->risk() !== null,
            false,
            $tool->risk(),
            trim($tool->addOn()) === '' ? 'Add-ons' : trim($tool->addOn()),
            $tool->capability(),
            true,
        );
    }

    /**
     * The names the shop's own tools take.
     *
     * @return array<string, true>
     */
    private function taken(): array
    {
        return $this->taken ??= TakenToolNames::of($this->others, self::class);
    }

    public static function prefixed(string $name, string $addOn): bool
    {
        foreach (self::prefixes($addOn) as $prefix) {
            if (\strlen($name) > \strlen($prefix) && str_starts_with($name, $prefix)) {
                return true;
            }
        }

        return false;
    }

    /**
     * "Parcel Co": parcelco_ and parcel_co_. None for an add-on without a name in letters or digits.
     *
     * @return list<string>
     */
    public static function prefixes(string $addOn): array
    {
        $words = preg_split('/[^a-z0-9]+/', strtolower($addOn), -1, PREG_SPLIT_NO_EMPTY);
        if ($words === false || $words === []) {
            return [];
        }

        return array_values(array_unique([implode('', $words) . '_', implode('_', $words) . '_']));
    }
}
