<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application\Adapters;

use OrillaCart\Extension\Data\ShopRecord;
use OrillaCart\Extension\Notifications\EmailPart;
use OrillaCart\Extension\Notifications\ShownEmail;
use OrillaCartExtensions\Packages\Application\Dto\LoadedPackage;
use OrillaCartExtensions\Packages\Application\Dto\RunTerms;
use OrillaCartExtensions\Packages\Application\ExtensionAssets;
use OrillaCartExtensions\Packages\Application\ScriptRunner;
use OrillaCartExtensions\Scripting\Application\ExtensionDeclarations;
use OrillaCartExtensions\Scripting\Domain\Ops;

/**
 * `email_part "points" { title: "Loyalty points", about: "customer"; fn pieces(email) }`: something the extension says in
 * the shop's emails, where the owner puts it (design 91). Its run only reads: a preview changes nothing. Its links and
 * pictures are the shop's own, or of the sites the manager granted it (`needs: { embed }`).
 */
final class ScriptedEmailPart extends ScriptedProvider implements EmailPart
{
    /**
     * @param array{kind: string, words: list<string>, name: ?string, props: array<string, mixed>, functions: array<string, string>, nested: list<array<string, mixed>>, handler: ?string} $declaration
     */
    public function __construct(LoadedPackage $loaded, array $declaration, ScriptRunner $runner, private readonly ?ExtensionAssets $assets = null)
    {
        parent::__construct($loaded, $declaration, $runner);
    }

    /** With the extension's own before it: an email that names a part gets no other extension's of the name. */
    public function id(): string
    {
        return ExtensionDeclarations::registeredName($this->loaded->slug, $this->kind(), parent::id());
    }

    public function title(): string
    {
        return $this->word('title') ?? parent::title();
    }

    public function description(): string
    {
        return $this->word('description') ?? '';
    }

    /** With its id: an extension may call itself anything (PLAN 975). */
    public function addOn(): string
    {
        return \sprintf('%s (%s)', $this->loaded->name, $this->loaded->slug);
    }

    public function about(): array
    {
        $about = $this->declaration['props']['about'] ?? null;

        return array_values(array_filter(array_map(static fn(mixed $record): ?ShopRecord => \is_string($record) ? ShopRecord::tryFrom($record) : null, \is_array($about) ? $about : [$about])));
    }

    public function pieces(ShownEmail $email): array
    {
        return $this->call('pieces', [self::told($email)], self::said(...), new RunTerms(onlyReads: true));
    }

    /**
     * The email as the script is told of it.
     *
     * @return array<string, mixed>
     */
    public static function told(ShownEmail $email): array
    {
        return [
            'kind' => $email->kind,
            'order' => $email->order,
            'customer' => $email->customerId,
            'product' => $email->productId,
            'for_shop' => $email->forShop,
            'preview' => $email->preview,
        ];
    }

    /**
     * What the script answered, as pieces the shop reads.
     *
     * @return list<array<string, mixed>>
     */
    public static function said(mixed $answer): array
    {
        $answer = Ops::plain($answer);
        $pieces = [];
        foreach (\is_array($answer) ? $answer : [] as $piece) {
            $fields = [];
            foreach (\is_array($piece) ? $piece : [] as $name => $value) {
                $fields[(string) $name] = $value;
            }
            $pieces[] = $fields;
        }

        return $pieces;
    }

    public function sites(): array
    {
        return $this->assets?->embeds($this->loaded->slug) ?? [];
    }

    private function word(string $name): ?string
    {
        $word = $this->declaration['props'][$name] ?? null;

        return \is_string($word) ? $this->loaded->word($word) : null;
    }
}
