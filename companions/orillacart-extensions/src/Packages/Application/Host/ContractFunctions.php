<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application\Host;

use OrillaCart\Extension\Cart\CartRefusal;
use OrillaCart\Extension\Checkout\Fee;
use OrillaCart\Extension\Home\HomeLine;
use OrillaCart\Extension\Home\HomeTile;
use OrillaCart\Extension\Home\HomeUrl;
use OrillaCart\Extension\Pricing\Adjustment;
use OrillaCartExtensions\Packages\Application\Values;
use OrillaCartExtensions\Scripting\Application\Context;
use OrillaCartExtensions\Scripting\Application\Dto\HostFunction;
use OrillaCartExtensions\Scripting\Application\Host\HostNamespace;
use OrillaCartExtensions\Scripting\Domain\Ops;
use OrillaCartExtensions\Scripting\Domain\ScriptError;

/**
 * What the other scripted contracts answer with: a cart rule's refusals, an order fee, a price adjustment, the
 * Home screen's tiles and lines, and HTML made safe for a product block.
 */
final readonly class ContractFunctions implements HostNamespace
{
    public function functions(): array
    {
        return [
            new HostFunction('cart.refuse', static fn(Context $c, mixed $message): CartRefusal => CartRefusal::cart(Values::text($message)), 1, 1, 'cart.refuse(message): the cart cannot be ordered as it is; the message says why', writes: false),
            new HostFunction('cart.refuse_line', static fn(Context $c, mixed $lineId, mixed $message): CartRefusal => CartRefusal::line(Ops::integer($lineId), Values::text($message)), 2, 2, 'cart.refuse_line(line_id, message): one line cannot be ordered as it is', writes: false),
            new HostFunction('fee.of', static fn(Context $c, mixed $label, mixed $amount, mixed $taxable = true, mixed $taxGroupId = null, mixed $asLine = false): Fee => new Fee(Values::text($label), $c->amount($amount) ?? '0', Ops::flag($taxable ?? true, 'taxable'), $taxGroupId === null ? null : Ops::integer($taxGroupId), Ops::flag($asLine ?? false, 'as_line')), 2, 5, 'fee.of(label, amount, taxable?, tax_group_id?, as_line?): a fee added to the order', writes: false),
            new HostFunction('price.adjustment', static fn(Context $c, mixed $label, mixed $amount, mixed $line = null, mixed $reason = ''): Adjustment => new Adjustment(Values::text($label), $c->amount($amount) ?? '0', $line === null ? null : Ops::integer($line), Values::text($reason)), 2, 4, 'price.adjustment(label, amount, line?, reason?): an amount taken off (negative) or added to the order or one of its lines', writes: false),
            new HostFunction('home.tile', static fn(Context $c, mixed $label, mixed $value, mixed $detail = '', mixed $url = ''): HomeTile => new HomeTile(Values::text($label), Values::text($value), Values::text($detail), self::homeUrl('home.tile', $url)), 2, 4, 'home.tile(label, value, detail?, url?): a figure on the Home screen, its label after "Extension", the extension\'s name and id; url a Shop page ("orders?status=processing"), an admin page, a path or an http(s) URL of the site', writes: false),
            new HostFunction('home.line', static function (Context $c, mixed $text, mixed $url = '', mixed $tone = 'warning'): HomeLine {
                $tone = Values::text($tone);
                if (!\in_array($tone, [HomeLine::ATTENTION, HomeLine::WARNING, HomeLine::INFO], true)) {
                    throw new ScriptError('home.line takes a tone of attention, warning or info');
                }

                return new HomeLine(Values::text($text), self::homeUrl('home.line', $url), $tone);
            }, 1, 3, 'home.line(text, url?, tone?): something that waits, on the Home screen, after "Extension", the extension\'s name and id; tone attention, warning or info', writes: false),
            new HostFunction('html.escape', static function (Context $c, mixed $text): string {
                $text = Values::text($text);
                // `"` and `'` take six bytes, `<`, `>` four, `&` five, a byte that is no UTF-8 three: asked before.
                $c->makes(\strlen($text) + 5 * (int) preg_match_all('/[&<>"\']/', $text) + (mb_check_encoding($text, 'UTF-8') ? 0 : 2 * \strlen($text)));

                return $c->text(htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
            }, 1, 1, 'html.escape(text): the text safe inside HTML', writes: false, helper: true),
        ];
    }

    /** A Home link as the screen takes it; one on another site is dropped there. */
    private static function homeUrl(string $function, mixed $url): string
    {
        $url = Values::text($url);
        if ($url !== '' && !HomeUrl::relative($url) && !HomeUrl::absolute($url)) {
            throw new ScriptError(\sprintf('%s takes a url that is a Shop page ("orders?status=processing"), an admin page ("admin.php?page=…"), a path of the site or an http(s) URL', $function));
        }

        return $url;
    }
}
