<?php

declare(strict_types=1);

namespace OrillaCart\Packages\Application\Adapters;

use OrillaCart\Extension\Home\HomeContributor;
use OrillaCart\Extension\Home\HomeLine;
use OrillaCart\Extension\Home\HomeTile;
use OrillaCart\Packages\Application\Dto\LoadedPackage;
use OrillaCart\Packages\Application\ScriptRunner;
use OrillaCart\Packages\Domain\HandlerFailed;
use OrillaCart\Scripting\Domain\Ops;
use OrillaCart\Shared\Domain\Text;
use OrillaCart\Shared\I18n\Translations;

/**
 * `home "id" { fn tiles(); fn needs_you() }`: home.tile() and home.line() lists on the Home screen. Each line and
 * tile begins with whose it is, so none reads as the shop's own ("Reconnect your payments", PLAN 969, 975).
 */
final class ScriptedHomeContributor extends ScriptedProvider implements HomeContributor
{
    /**
     * @param array{kind: string, words: list<string>, name: ?string, props: array<string, mixed>, functions: array<string, string>, nested: list<array<string, mixed>>, handler: ?string} $declaration
     */
    public function __construct(LoadedPackage $loaded, array $declaration, ScriptRunner $runner, private readonly ?Translations $translations = null)
    {
        parent::__construct($loaded, $declaration, $runner);
    }

    public function tiles(): array
    {
        return array_map(fn(HomeTile $tile): HomeTile => new HomeTile($this->named($tile->label), $tile->value, $tile->detail, $tile->url), $this->listOf('tiles', HomeTile::class));
    }

    public function needsYou(): array
    {
        return array_map(fn(HomeLine $line): HomeLine => new HomeLine($this->named($line->text), $line->url, $line->tone), $this->listOf('needs_you', HomeLine::class));
    }

    /**
     * The words after whose they are, in the shop's words: "Extension", the name the extension chose (it may call
     * itself anything, "OrillaCart" too, PLAN 975) and its id. The extension's translations cannot drop them.
     */
    private function named(string $text): string
    {
        $named = Text::of('Extension “%1$s” (%2$s): %3$s', $this->loaded->package->name(), $this->loaded->package->slug(), $text);

        return $this->translations?->text($named) ?? (string) $named;
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return list<T>
     */
    private function listOf(string $function, string $class): array
    {
        if (!$this->has($function)) {
            return [];
        }
        try {
            $answer = $this->call($function, []);
        } catch (HandlerFailed) {
            return [];
        }
        $items = [];
        foreach (Ops::iterable($answer === null ? [] : $answer) as $item) {
            $checked = $this->expect($item, $class, $function);
            \assert($checked instanceof $class);
            $items[] = $checked;
        }

        return $items;
    }
}
