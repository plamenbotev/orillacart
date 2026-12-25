<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application\Host;

use OrillaCartExtensions\Scripting\Application\Context;
use OrillaCartExtensions\Scripting\Application\Dto\HostFunction;
use OrillaCartExtensions\Scripting\Application\ExtensionMarkup;
use OrillaCartExtensions\Scripting\Application\Host\HostNamespace;
use OrillaCartExtensions\Scripting\Application\Views;
use OrillaCartExtensions\Scripting\Domain\CleanHtml;
use OrillaCartExtensions\Scripting\Domain\Money;
use OrillaCartExtensions\Scripting\Domain\Ops;
use OrillaCartExtensions\Scripting\Domain\ScriptError;

/**
 * What an extension shows (design 83): `view()` renders one of its templates with the values the script prepared,
 * and `html.clean()` makes HTML from elsewhere (a product's description, an answer from a service) safe to print.
 * Both give HTML as a value only the host makes, the one kind a template prints as it stands. `price.text()` writes
 * money as the shop writes prices, for a sentence the script puts together.
 */
final readonly class ViewFunctions implements HostNamespace
{
    public function __construct(private Views $views, private ExtensionMarkup $markup) {}

    public function functions(): array
    {
        $outside = static fn(Context $c): never => throw new ScriptError('views.show works in the tests of an extension\'s files.');

        return HostFunction::reading([
            new HostFunction('view', fn(Context $c, mixed $template, mixed $data = []): CleanHtml => $this->views->value($c->grant->extension, Ops::text($template), $data ?? [], $c), 1, 2, 'view("card.html", data?): one of the extension\'s templates rendered with the data, as HTML another template prints as it stands'),
            new HostFunction('html.clean', function (Context $c, mixed $html): CleanHtml {
                $html = Ops::text($html);
                // Cleaning reads and writes the piece again: a few times its size, asked before.
                $c->makes(3 * \strlen($html));

                return CleanHtml::cleaned($this->markup->of($c->grant->extension)->html($html, true));
            }, 1, 1, 'html.clean(html): the HTML with what a page may not hold taken out (scripts, styles, frames, handlers), to print in a template as it stands'),
            new HostFunction('price.text', function (Context $c, mixed $amount): string {
                if (!$amount instanceof Money) {
                    throw new ScriptError(\sprintf('price.text takes money, not %s: money("4.90")', Ops::kind($amount)));
                }
                $c->makes(64);

                return $this->views->price($amount);
            }, 1, 1, 'price.text(amount): the money written as the shop writes prices ("$4.90"), in its own currency, never converted; for a sentence a template prints (a template prints money so by itself)'),
            new HostFunction('views.show', $outside, 2, 3, 'views.show(kind, name, { settings, query, arguments, product }): one of the extension\'s views drawn as the shop draws it, { html, data }: a site_block or product_block with its settings, a page, an admin_page or a GET route with its query, a slot or an email_part with its arguments ([{ kind, order, customer, product, for_shop }] for an email part); a product_block for the product mockup of the id product, else the first. In a test\'s own body alone', HostFunction::TESTS, madeInTests: $outside),
        ]);
    }
}
