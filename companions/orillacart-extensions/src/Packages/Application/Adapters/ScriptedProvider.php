<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application\Adapters;

use OrillaCart\Extension\ProviderUnavailable;
use OrillaCart\Extension\Setting;
use OrillaCart\Extension\Settings;
use OrillaCartExtensions\Packages\Application\Debugging;
use OrillaCartExtensions\Packages\Application\Dto\LoadedPackage;
use OrillaCartExtensions\Packages\Application\Dto\PackageManifest;
use OrillaCartExtensions\Packages\Application\Dto\RunTerms;
use OrillaCartExtensions\Packages\Application\ScriptRunner;
use OrillaCartExtensions\Packages\Application\Values;
use OrillaCartExtensions\Packages\Domain\HandlerFailed;
use OrillaCartExtensions\Scripting\Domain\Ops;
use OrillaCartExtensions\Scripting\Domain\ScriptError;

/**
 * What the scripted providers share: the declaration they stand for, its settings, and running one of its
 * functions with the shop's records as script values.
 *
 * @phpstan-type Declaration array{kind: string, words: list<string>, name: ?string, props: array<string, mixed>, functions: array<string, string>, nested: list<array<string, mixed>>, handler: ?string}
 */
abstract class ScriptedProvider
{
    /**
     * @param Declaration $declaration
     */
    public function __construct(
        protected readonly LoadedPackage $loaded,
        protected readonly array $declaration,
        protected readonly ScriptRunner $runner,
    ) {}

    public function id(): string
    {
        return $this->declaration['name'] ?? $this->loaded->slug;
    }

    /** The declaration's kind: `payment_gateway`, `order_column`, … */
    public function kind(): string
    {
        return $this->declaration['kind'];
    }

    /** @return list<Setting> the `settings` block inside the declaration */
    public function settings(): array
    {
        /** @var list<array{kind: string, words: list<string>, name: ?string, props: array<string, mixed>, functions: array<string, string>, nested: list<array<string, mixed>>, handler: ?string}> $nested */
        $nested = $this->declaration['nested'];

        $settings = new PackageManifest($nested)->settings();

        return $this->loaded->translations?->settings($this->loaded->slug, ...$settings) ?? $settings;
    }

    /** Whose the settings the shop saves for it are (SettingsHolder): this extension's, whatever another names its own. */
    public function settingsHolder(): string
    {
        return self::holderOf($this->loaded->slug);
    }

    public static function holderOf(string $extension): string
    {
        return 'orillacart-extensions:' . $extension;
    }

    /** What the shop calls the provider: its declared name, else the extension's. */
    protected function title(): string
    {
        $name = $this->declaration['props']['name'] ?? null;

        return $this->loaded->word(\is_string($name) && $name !== '' ? $name : $this->loaded->name);
    }

    protected function has(string $function): bool
    {
        return ScriptRunner::has($this->declaration, $function);
    }

    /**
     * Runs the declaration's function; a script that says it cannot reach its provider, broke, or answered what is no
     * answer to it, raises what the shop expects of any provider.
     *
     * @template T
     *
     * @param list<mixed>        $args  the Settings the shop keeps for it are handed over as a map, and the secrets
     *                                  among them hidden in all the run leaves
     * @param \Closure(mixed): T $read  what the shop makes of its answer (ScriptRunner::run())
     *
     * @return T
     *
     * @throws ProviderUnavailable
     * @throws HandlerFailed for a `refused` failure, which each caller turns into its own answer
     */
    protected function call(string $function, array $args, \Closure $read, RunTerms $terms = new RunTerms()): mixed
    {
        $secrets = [];
        foreach ($args as $at => $arg) {
            if ($arg instanceof Settings) {
                $args[$at] = Values::settings($arg);
                $secrets = [...$secrets, ...array_filter(array_intersect_key($args[$at], array_flip(Debugging::declaredSecret($this->settings()))), \is_string(...))];
            }
        }
        try {
            return $this->runner->run($this->loaded, ScriptRunner::method($this->declaration, $function), $args, $read, $terms->hiding(array_values($secrets)));
        } catch (HandlerFailed $e) {
            if ($e->kind === HandlerFailed::REFUSED) {
                throw $e;
            }

            throw new ProviderUnavailable($this->title(), $e->getMessage(), $e);
        }
    }

    /**
     * Reads an answer that is one of these.
     *
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return \Closure(mixed): T
     */
    protected static function one(string $class, string $function): \Closure
    {
        return static fn(mixed $answer): object => $answer instanceof $class
            ? $answer
            : throw new ScriptError(\sprintf('"%s" answered %s where %s was expected.', $function, Ops::kind($answer), new \ReflectionClass($class)->getShortName()));
    }

    /**
     * As one(), or nothing.
     *
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return \Closure(mixed): (T|null)
     */
    protected static function oneOrNone(string $class, string $function): \Closure
    {
        $one = self::one($class, $function);

        return static fn(mixed $answer): ?object => $answer === null ? null : $one($answer);
    }

    /**
     * Reads an answer that is a list of these; nothing is none.
     *
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return \Closure(mixed): list<T>
     */
    protected static function each(string $class, string $function): \Closure
    {
        $one = self::one($class, $function);

        return static fn(mixed $answer): array => array_values(array_map($one, Ops::iterable($answer)));
    }

    /**
     * Reads the answer of a function that is called for what it does.
     *
     * @return \Closure(mixed): null
     */
    protected static function nothing(): \Closure
    {
        return static fn(mixed $answer): null => null;
    }

    /** A required setting left empty: the provider is not ready. */
    protected function missingSetting(Settings $settings): ?string
    {
        $missing = $settings->missing($this->settings());

        return $missing === null ? null : \sprintf('Enter %s.', lcfirst($missing->label));
    }
}
