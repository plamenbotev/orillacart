<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Assistant;

use OrillaCart\Assistant\Application\AssistantTools;
use OrillaCart\Assistant\Application\CallDescriptions;
use OrillaCart\Assistant\Application\Dto\Caller;
use OrillaCart\Assistant\Application\Dto\ToolDefinition;
use OrillaCart\Assistant\Application\Dto\ToolOutcome;
use OrillaCart\Assistant\Application\ToolSource;
use OrillaCart\Assistant\Application\ToolSources;
use OrillaCart\Shared\Security\Capability;
use OrillaCart\Shared\Security\Shows;
use OrillaCart\Tests\Fixtures\Http\FakeAuthorization;
use PHPUnit\Framework\TestCase;

/**
 * PLAN 1174: a tool's answer, and a refusal's details, are held to the rights of the views in them (#[Shows]), as a
 * REST answer is, whichever way the tool is reached: the MCP server and WordPress's abilities both call it through
 * AssistantTools. A tool under the catalog's right cannot hand out a customer.
 */
final class ToolAnswersShownTest extends TestCase
{
    public function testAnAnswerWithAViewTheCallerMayNotSeeIsRefused(): void
    {
        $outcome = $this->tools([Capability::VIEW_CATALOG])->call('peek', [], new Caller(1, null, false));

        self::assertNotNull($outcome);
        self::assertTrue($outcome->isError());
        self::assertNull($outcome->data, 'nothing of the view is passed on');
    }

    public function testARefusalsDetailsAreHeldToTheSameRights(): void
    {
        $outcome = $this->tools([Capability::VIEW_CATALOG])->call('peek_refused', [], new Caller(1, null, false));

        self::assertNotNull($outcome);
        self::assertTrue($outcome->isError());
        self::assertNull($outcome->data);
    }

    public function testAnAnswerTheCallerMaySeeIsPassedOn(): void
    {
        $outcome = $this->tools([Capability::VIEW_CATALOG, Capability::VIEW_CUSTOMERS])->call('peek', [], new Caller(1, null, false));

        self::assertNotNull($outcome);
        self::assertFalse($outcome->isError());
        self::assertIsObject($outcome->data);
        self::assertSame('ada@example.com', get_object_vars($outcome->data)['email'] ?? null);
    }

    /** @param list<string> $rights */
    private function tools(array $rights): AssistantTools
    {
        $source = new class implements ToolSource {
            public function tools(): array
            {
                return [
                    new ToolDefinition('peek', 'Peek', 'Reads.', ['type' => 'object'], true, false, true, null, 'Catalog', Capability::VIEW_CATALOG),
                    new ToolDefinition('peek_refused', 'Peek', 'Reads.', ['type' => 'object'], true, false, true, null, 'Catalog', Capability::VIEW_CATALOG),
                ];
            }

            public function run(ToolDefinition $tool, array $arguments, Caller $caller): ToolOutcome
            {
                // A customer's record, as a view that needs the customers' right.
                $customer = new #[Shows(Capability::VIEW_CUSTOMERS)] class {
                    public string $email = 'ada@example.com';
                };

                return $tool->name === 'peek' ? ToolOutcome::done($customer) : ToolOutcome::refused('No.', ['customer' => $customer]);
            }
        };
        $sources = new class ($source) implements ToolSources {
            public function __construct(private readonly ToolSource $source) {}

            public function all(): array
            {
                return [$this->source];
            }
        };
        $descriptions = new class implements CallDescriptions {
            public function all(): array
            {
                return [];
            }
        };

        return new AssistantTools($sources, new FakeAuthorization(true, $rights, 1), $descriptions);
    }
}
