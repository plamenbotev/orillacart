<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Platform\I18n\GettextTranslations;
use OrillaCart\Shared\I18n\Language;
use OrillaCart\Tests\Fixtures\I18n\FakeContentLanguages;
use OrillaCart\Tests\Fixtures\I18n\TranslationServiceContract;
use OrillaCart\Tests\Fixtures\I18n\WpmlStringFunctions;
use OrillaCart\Translations\Application\TranslationService;
use OrillaCart\Translations\Infrastructure\WordPress\WpmlStringPackages;

/**
 * WPML's string packages, to the same contract as the tests' service (FakeTranslationServiceTest). WPML String
 * Translation is commercial and not in wp-env: its documented hooks and functions stand in for it
 * (https://wpml.org/documentation/support/string-package-translation/), holding packages, strings and
 * translations as WPML does: a package's strings and their translations go when the package is deleted.
 */
final class WpmlStringPackagesContractTest extends TranslationServiceContract
{
    private const array HOOKS = ['wpml_register_string', 'wpml_delete_package', 'wpml_switch_language', 'wpml_current_language', 'wpml_translate_string'];

    private string $language = 'en';
    /** @var array<string, list<string>> the keys of each package's strings ("context|name"), by the package's name */
    private array $strings = [];

    protected function setUp(): void
    {
        WpmlStringFunctions::load();
        add_action('wpml_register_string', function (mixed $value, mixed $name, mixed $package): void {
            // A string is its package's, as WPML keeps it: the same name in two packages is two strings.
            if (\is_string($name) && \is_array($package) && \is_string($package['name'] ?? null)) {
                $key = self::key($package, $name);
                $this->strings[$package['name']][] = $key;
                WpmlStringFunctions::$ids[$key] ??= \count(WpmlStringFunctions::$ids) + 1;
            }
        }, 10, 3);
        add_action('wpml_delete_package', function (mixed $name): void {
            if (!\is_string($name)) {
                return;
            }
            foreach ($this->strings[$name] ?? [] as $string) {
                unset(WpmlStringFunctions::$finished[WpmlStringFunctions::$ids[$string]], WpmlStringFunctions::$ids[$string]);
            }
            unset($this->strings[$name]);
        });
        add_action('wpml_switch_language', function (mixed $code): void {
            $this->language = \is_string($code) ? $code : 'en';
        });
        add_filter('wpml_current_language', fn(): string => $this->language);
        // A finished translation in the language shown, else the string itself, as WPML answers.
        add_filter('wpml_translate_string', function (mixed $value, mixed $name, mixed $package): mixed {
            $id = \is_string($name) && \is_array($package) ? WpmlStringFunctions::$ids[self::key($package, $name)] ?? null : null;

            return $id === null ? $value : WpmlStringFunctions::$finished[$id][$this->language]['value'] ?? $value;
        }, 10, 3);
    }

    protected function tearDown(): void
    {
        foreach (self::HOOKS as $hook) {
            remove_all_filters($hook);
        }
        WpmlStringFunctions::reset();
    }

    /**
     * A package's string as WPML tells it from another's: its context (the kind's slug and the package's name), then
     * its name, as icl_get_string_id() is asked for it.
     *
     * @param array<array-key, mixed> $package
     */
    private static function key(array $package, string $name): string
    {
        return sanitize_title(\is_string($package['kind'] ?? null) ? $package['kind'] : '') . '-' . (\is_string($package['name'] ?? null) ? $package['name'] : '') . '|' . $name;
    }

    protected function service(): TranslationService
    {
        return new WpmlStringPackages(new FakeContentLanguages([new Language('en', 'en_US', 'English'), new Language('de', 'de_DE', 'Deutsch'), new Language('fr', 'fr_FR', 'Français')]), new GettextTranslations());
    }
}
