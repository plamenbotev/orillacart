<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Assistant;

use OrillaCart\Assistant\Application\Dto\AssistantChoices;
use OrillaCart\Assistant\Application\RouteTools;
use OrillaCart\Extension\Assistant\Tool as ExtensionTool;
use OrillaCart\Ordering\Http\RunOrderActionAction;
use OrillaCart\Shared\Http\Routing\Tool;
use OrillaCartExtensions\Packages\Http\PackageRunRoutes;
use PHPUnit\Framework\TestCase;

final class AssistantChoicesTest extends TestCase
{
    public function testEveryRiskIsAskedAboutUntilTheOwnerChooses(): void
    {
        self::assertSame(Tool::RISKS, AssistantChoices::fromArray(null)->ask);
    }

    /**
     * PLAN 1005: a tool that runs an extension's or an add-on's code may move money or tell customers: an owner who
     * wants to be asked about any one risk is asked before it, and one who wants to be asked about none is not.
     */
    public function testAToolThatRunsCodeAsksWheneverAnyRiskDoes(): void
    {
        foreach ([
            'the console' => new \ReflectionMethod(PackageRunRoutes::class, 'run')->getAttributes(ExtensionTool::class)[0]->newInstance()->risk,
            'an add-on\'s order action' => RouteTools::risk(RouteTools::attribute(RunOrderActionAction::class, '/orders/{id}/actions/{action}', 'POST'), 'POST'),
        ] as $action => $risk) {
            foreach (Tool::RISKS as $only) {
                self::assertTrue(new AssistantChoices(ask: [$only])->asksBefore($risk), "{$action} asks an owner who asks only about {$only}");
            }
            self::assertFalse(new AssistantChoices(ask: [])->asksBefore($risk), "{$action} runs for an owner who asks about nothing");
        }
    }

    public function testWhatTheOwnerUntickedStaysUnticked(): void
    {
        $choices = new AssistantChoices(ask: [Tool::DELETING, Tool::PUBLISHING]);

        self::assertSame([Tool::DELETING, Tool::PUBLISHING], AssistantChoices::fromArray($choices->toArray())->ask);
    }

    public function testARiskThatCameLaterIsAskedAboutOnChoicesSavedBeforeIt(): void
    {
        // Saved when there were four risks, with only deleting ticked: publishing and changes were never theirs to untick.
        $stored = ['ask' => [Tool::DELETING], 'risks' => [Tool::MONEY, Tool::DELETING, Tool::CUSTOMERS, Tool::OPENING]];

        self::assertSame([Tool::DELETING, Tool::PUBLISHING, Tool::CHANGES], AssistantChoices::fromArray($stored)->ask);
    }

    public function testPublishingIsNotEmailingCustomers(): void
    {
        $choices = new AssistantChoices(ask: [Tool::PUBLISHING]);

        self::assertTrue($choices->asksBefore(Tool::PUBLISHING));
        self::assertFalse($choices->asksBefore(Tool::CUSTOMERS));
    }

    public function testAYesForAWhileIsOnlyForChangesAndPagesAndAsLongAsChosen(): void
    {
        $choices = AssistantChoices::fromArray(null);
        self::assertSame(60, $choices->allowMinutes, 'an hour unless the owner chooses');
        foreach ([Tool::MONEY, Tool::DELETING, Tool::CUSTOMERS, Tool::OPENING, null] as $risk) {
            self::assertSame(0, $choices->allowsFor($risk), (string) $risk);
        }
        self::assertSame(60, $choices->allowsFor(Tool::CHANGES));
        self::assertSame(60, $choices->allowsFor(Tool::PUBLISHING));

        self::assertSame(0, AssistantChoices::fromArray(new AssistantChoices(allowMinutes: 0)->toArray())->allowsFor(Tool::CHANGES));
        self::assertSame(60, AssistantChoices::fromArray(['allowMinutes' => 100000])->allowMinutes, 'a length not offered is the default');
    }
}
