<?php

declare(strict_types=1);

namespace OrillaCart\Packages\Application;

use OrillaCart\Extension\Assistant\AssistantText;
use OrillaCart\Extension\Registry;
use OrillaCart\Scripting\Application\ScriptGuide;
use OrillaCart\Shared\Extension\Registrant;

/** What the assistant reads before it writes an extension: the reference to the script language and the written guide. */
final readonly class AssistantGuides implements Registrant
{
    public function __construct(private AddOnEventReference $reference, private ScriptGuide $guide) {}

    public function register(Registry $registry): void
    {
        $registry->assistantText(new AssistantText(
            'orillacart://extensions/reference',
            'extensions_reference',
            'How to write an extension',
            'The script language extensions are written in, the declarations the shop takes, every host function with what it takes and needs, what each event hands its handler, the events this shop\'s add-ons declare (addon_events) and what each template slot passes. The guide (extensions_guide) explains them.',
            $this->reference->json(...),
            'application/json',
        ));
        $registry->assistantText(new AssistantText(
            'orillacart://extensions/guide',
            'extensions_guide',
            'The guide to writing an extension',
            'The written guide: what an extension is, each declaration with examples, what the handlers receive (events, slots, providers), objects and fields, routes and templates, tests. Read it with the reference.',
            $this->guide->markdown(...),
        ));
    }
}
