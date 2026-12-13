<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Platform\Twig;

use OrillaCart\Packages\Application\PackageTemplates;
use OrillaCart\Platform\Twig\ExtensionWordsVisitor;
use OrillaCart\Platform\Twig\PackageTemplateLoader;
use OrillaCart\Platform\Twig\ShopExtension;
use OrillaCart\Platform\Twig\StorefrontSandbox;
use OrillaCart\Shared\WordPress\SlotContent;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Error\SyntaxError;
use Twig\Extension\SandboxExtension;
use Twig\TwigFunction;

/**
 * An extension's template fills a slot only from its override of the shop's template the slot is in (PLAN 887),
 * and with the name alone (PLAN 890): with arguments of its choosing it would hand the other extensions' slots a
 * customer or an order it made up, and print their answer.
 */
final class ExtensionSlotCallsTest extends TestCase
{
    public function testEverySlotHasTheShopsTemplateItIsIn(): void
    {
        $slots = array_keys(ExtensionWordsVisitor::SLOT_TEMPLATES);
        sort($slots);
        self::assertSame(SlotContent::SLOTS, $slots);
        foreach (ExtensionWordsVisitor::SLOT_TEMPLATES as $slot => $template) {
            $given = implode('', array_map(static fn(array $path): string => ', ' . implode('.', $path), ShopExtension::GIVEN[$slot] ?? []));
            $source = str_replace(' ?? null', '', (string) file_get_contents(\dirname(__DIR__, 4) . '/templates/' . $template));
            self::assertStringContainsString("slot('{$slot}'{$given})", $source, $slot . ': an override is given what the shop\'s template gives');
        }
    }

    public function testAnOverrideFillsTheSlotsOfTheTemplateItReplaces(): void
    {
        self::assertSame('[the page\'s account_after]', self::twig('storefront/account.html.twig', "{{ slot('account_after') }}")->render('storefront/account.html.twig'));
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function refused(): iterable
    {
        yield 'its own template, with a customer made up' => ['x/greeter/t.html.twig', "{% for id in 1..3 %}{{ slot('account_after', 'points', {id: id}) }}{% endfor %}", 'slot("account_after") is filled from storefront/account.html.twig'];
        yield 'an override, of another template\'s slot' => ['storefront/account.html.twig', "{{ slot('receipt_after', 1001) }}", 'slot("receipt_after") is filled from storefront/receipt.html.twig'];
        yield 'an override, with a customer made up' => ['storefront/account.html.twig', "{{ slot('account_after', 'points', {id: 7}) }}", 'slot("account_after") is written with the name alone'];
        yield 'a name that is worked out' => ['storefront/account.html.twig', "{{ slot('account' ~ '_after') }}", 'takes the slot\'s name written as a string'];
        yield 'a slot there is not' => ['storefront/account.html.twig', "{{ slot('order_paid') }}", 'one of the shop\'s slots'];
    }

    #[DataProvider('refused')]
    public function testAnExtensionsTemplateFillsNoOtherSlot(string $name, string $source, string $message): void
    {
        $this->expectException(SyntaxError::class);
        $this->expectExceptionMessage($message);
        self::twig($name, $source)->render($name);
    }

    private static function twig(string $name, string $source): Environment
    {
        $templates = new class ([$name => $source]) implements PackageTemplates {
            /** @param array<string, string> $sources */
            public function __construct(private readonly array $sources) {}

            public function source(string $name): ?string
            {
                return $this->sources[$name] ?? null;
            }

            public function owner(string $name): ?string
            {
                return isset($this->sources[$name]) ? 'greeter' : null;
            }
        };
        $loader = new PackageTemplateLoader($templates);
        $twig = new Environment($loader, ['strict_variables' => true, 'autoescape' => false]);
        $twig->addExtension(new SandboxExtension(StorefrontSandbox::policy(), false, $loader));
        $twig->addFunction(new TwigFunction('slot', static fn(string $slot, mixed ...$arguments): string => '[' . $slot . ':' . implode(',', array_map(static fn(mixed $argument): string => \is_scalar($argument) ? (string) $argument : '?', $arguments)) . ']', ['is_variadic' => true]));
        $twig->addFunction(new TwigFunction(ExtensionWordsVisitor::PREFIX . 'slot', static fn(string $slot): string => '[the page\'s ' . $slot . ']'));
        $twig->addNodeVisitor(new ExtensionWordsVisitor());

        return $twig;
    }
}
