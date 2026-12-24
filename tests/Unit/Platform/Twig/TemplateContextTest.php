<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Platform\Twig;

use OrillaCart\Platform\Serialization\SerializerFactory;
use OrillaCart\Platform\Twig\TwigRenderer;
use OrillaCart\Shared\View\TemplateContextSource;
use OrillaCart\Translations\Application\Dto\ContentLanguageView;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

/** What is added to a template's context is found by the records the page was given, as the shop gave them. */
final class TemplateContextTest extends TestCase
{
    public function testASourceSeesTheRecordsThemselvesAndTheTemplateWhatItAdded(): void
    {
        $source = new class implements TemplateContextSource {
            public function add(string $template, array $context): array
            {
                $record = $context['record'] ?? null;

                return $record instanceof ContentLanguageView ? ['courier' => ['note' => 'for ' . $record->name]] : [];
            }
        };
        $twig = new Environment(new ArrayLoader(['page' => '{{ record.name }}: {{ ext.courier.note }}']), ['strict_variables' => true]);
        $renderer = new TwigRenderer($twig, new SerializerFactory()->create(), sources: [$source]);
        $given = ['record' => new ContentLanguageView('de', 'de_DE', 'Deutsch', false)];

        self::assertSame('Deutsch: for Deutsch', $renderer->render('page', $given));
    }
}
