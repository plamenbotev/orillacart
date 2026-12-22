<?php

declare(strict_types=1);

namespace OrillaCart\Packages\Application\Host;

use OrillaCart\Scripting\Application\Context;
use OrillaCart\Scripting\Application\Dto\HostFunction;
use OrillaCart\Scripting\Application\Host\HostNamespace;
use OrillaCart\Scripting\Application\Views;
use OrillaCart\Scripting\Domain\CleanHtml;
use OrillaCart\Scripting\Domain\Ops;
use OrillaCart\Scripting\Domain\ScriptError;
use OrillaCart\Shared\Domain\Money;
use OrillaCart\Shared\View\HtmlCleaner;
use OrillaCart\Shared\View\MoneyText;

/**
 * What an extension shows (design 83): `view()` renders one of its templates with the values the script prepared,
 * and `html.clean()` makes HTML from elsewhere (a product's description, an answer from a service) safe to print.
 * Both give HTML as a value only the host makes, the one kind a template prints as it stands. `price.text()` writes
 * money as the shop writes prices, for a sentence the script puts together.
 */
final readonly class ViewFunctions implements HostNamespace
{
    public function __construct(private Views $views, private HtmlCleaner $cleaner, private MoneyText $money) {}

    public function functions(): array
    {
        return HostFunction::reading([
            new HostFunction('view', fn(Context $c, mixed $template, mixed $data = []): CleanHtml => $this->views->value($c->grant->extension, Ops::text($template), $data ?? [], $c), 1, 2, 'view("card.html", data?): one of the extension\'s templates rendered with the data, as HTML another template prints as it stands'),
            new HostFunction('html.clean', function (Context $c, mixed $html): CleanHtml {
                $html = Ops::text($html);
                // Cleaning reads and writes the piece again: a few times its size, asked before.
                $c->makes(3 * \strlen($html));

                return CleanHtml::cleaned($this->cleaner->clean($html, $c->grant->extension, true));
            }, 1, 1, 'html.clean(html): the HTML with what a page may not hold taken out (scripts, styles, frames, handlers), to print in a template as it stands'),
            new HostFunction('price.text', function (Context $c, mixed $amount): string {
                if (!$amount instanceof Money) {
                    throw new ScriptError(\sprintf('price.text takes money, not %s: money("4.90")', Ops::kind($amount)));
                }
                $c->makes(64);

                return $this->money->text($amount, Ops::currencyOf($amount));
            }, 1, 1, 'price.text(amount): the money written as the shop writes prices ("$4.90"), in its own currency, never converted; for a sentence a template prints (a template prints money so by itself)'),
        ]);
    }
}
