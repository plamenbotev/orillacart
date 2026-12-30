<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Unit\Scripting;

use OrillaCartExtensions\Scripting\Application\ExtensionDeclarations;
use OrillaCartExtensions\Scripting\Application\ScriptReference;
use OrillaCartExtensions\Scripting\Domain\Parser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** What a package's declarations may say, found as it compiles instead of an extension that never runs. */
final class ExtensionDeclarationsTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function mistakes(): iterable
    {
        yield 'a misspelt kind' => ['paymnet_gateway "x" { fn start(s) { return null } }', '"paymnet_gateway" is not something an extension declares: did you mean "payment_gateway"?'];
        yield 'an event the shop does not have' => ['on order_plced fn(event) { }', 'The shop has no event "order_plced": did you mean "order_placed"?'];
        yield 'an add-on\'s event with no name' => ['on addon_ fn(event) { }', 'The shop has no event "addon_"'];
        yield 'a schedule there is not' => ['every "hourli" fn() { }', 'every runs hourly, twicedaily, daily, weekly, not "hourli"'];
        yield 'a slot there is not' => ['slot "product_afterdetails" { template: "x.html" }', 'did you mean "product_after_details"?'];
        yield 'a misspelt option' => ['payment_gateway "x" { nmae: "X"; fn start(s) { return null } }', 'payment_gateway x takes no "nmae": did you mean "name"?'];
        yield 'a function the shop does not call' => ['shipping_method "x" { fn quote(s) { return [] } fn qoute(s) { return [] } }', 'has no function "qoute" the shop calls: did you mean "quote"?'];
        yield 'a function it cannot do without' => ['payment_gateway "x" { name: "X" }', 'payment_gateway x needs "fn start(…)"'];
        yield 'more parameters than the shop gives' => ['cart_rule "x" { fn check(cart, more) { return [] } }', 'the shop gives "check" 1 argument, not 2'];
        yield 'a handler with too many parameters' => ['route GET "/x" fn(request, more) { }', 'the shop gives its function 1 argument, not 2'];
        yield 'a route without its handler' => ['route GET "/x" { who: public }', 'route GET /x needs its function'];
        yield 'a method a route does not answer' => ['route FETCH "/x" fn(request) { }', 'A route answers GET, POST, PUT, PATCH, DELETE, not "FETCH"'];
        yield 'a path without its slash' => ['page "shop/x" fn(request) { }', 'The path starts with "/"'];
        yield 'fields on what has none' => ['fields on coupon { a: text }', 'Fields are written fields on product|order|customer'];
        yield 'a permission there is not' => ['extension "x" { needs: { order: read } }', 'An extension cannot ask for "order": did you mean "orders"?'];
        yield 'a level there is not' => ['extension "x" { needs: { customers: write } }', 'customers has no "write": it is asked for as read, create or group'];
        yield 'a site to show that is an address' => ['extension "x" { needs: { embed: ["https://maps.example/x"] } }', 'embed lists hosts by name'];
        yield 'a host with a line after it' => ['extension "x" { needs: { http: ["api.example\n"] } }', 'http lists hosts by name'];
        yield 'a host that is an address' => ['extension "x" { needs: { http: ["https://api.example"] } }', 'http lists hosts by name'];
        yield 'a declaration twice' => ["job \"a\" fn(p) { }\njob \"a\" fn(p) { }", '"job a" is declared twice (the first at line 1)'];
        yield 'settings inside a cart rule' => ["cart_rule \"x\" {\n  settings { a: text }\n  fn check(c) { return [] }\n}", '"settings" cannot be declared inside cart_rule'];
        yield 'a job pushed that is not declared' => ['fn f() { jobs.push("remind", {}) }', 'The extension declares no job "remind"'];
        yield 'an object used that is not declared' => ['fn f() { return objects.ticket.find(1) }', 'The extension declares no object "ticket"'];
        yield 'a right there is not' => ['route GET "/x" { right: order } fn(request) { }', 'The shop has no right "order": did you mean "orders"?'];
        yield 'a header that is a sign-in' => ['route POST "/x" { headers: ["authorization"] } fn(request) { }', 'A script cannot read the header "authorization"'];
        yield 'a header that is no text' => ['route POST "/x" { headers: [5] } fn(request) { }', 'A script cannot read the header written here'];
        yield 'a sign-in a gateway names' => ['payment_gateway "x" { name: "X"; headers: ["cookie"]; fn start(session, settings) { return payment.offline() } }', 'A script cannot read the header "cookie"'];
        yield 'headers that are no list' => ['route POST "/x" { headers: "x-acme-signature" } fn(request) { }', 'headers lists 1 to 5 headers'];
        yield 'too many headers' => ['route POST "/x" { headers: ["a-sig", "b-sig", "c-sig", "d-sig", "e-sig", "f-sig"] } fn(request) { }', 'headers lists 1 to 5 headers'];
        yield 'a right that is no word' => ['admin_page "/x" { title: "X", template: "x.html", right: 5 } fn(request) { }', 'right names one of the shop\'s rights'];
        yield 'everything as a right' => ['assistant_tool "x" { right: manage_orillacart; fn run(input, call) { return {} } }', 'The shop has no right "manage_orillacart"'];
        yield 'a right on a route for visitors' => ['route GET "/x" { who: public, right: orders } fn(request) { }', 'A right is for a route of the staff: leave out who, or the right'];
        yield 'a home with nothing to show' => ['home "x" { }', 'home x needs "fn tiles()", "fn needs_you()" or both'];
        yield 'a slot\'s template out of its folder' => ['slot "product_after_details" { template: "../../storefront/promotion-progress.html" }', 'template is a path in the extension\'s templates folder'];
        yield 'a page\'s template out of its folder' => ['page "/help" { template: "parts/../../../storefront/x.html" } fn(request) { return {} }', 'template is a path in the extension\'s templates folder'];
        yield 'an admin page\'s template out of its folder' => ['admin_page "/x" { title: "X", template: "./x.html" } fn(request) { return {} }', 'template is a path in the extension\'s templates folder'];
        yield 'order notes without the orders' => ['on order_note_added fn(event) { }', 'on order_note_added is given every note written on an order, those for the staff only included: ask for it with needs: { orders: read }'];
        yield 'an order needing attention without the orders' => ['on order_needs_attention fn(event) { }', 'ask for it with needs: { orders: read }'];
        yield 'an order search without the orders' => ['order_filter "refs" { label: "Ref"; fn find(text) { return [] } }', 'what the staff type to search the orders'];
        yield 'a frame on the checkout not asked for' => ['slot "checkout_after_details" { template: "x.html", assets: ["x.js"] }', 'ask for it with needs: { checkout: show }'];
        yield 'a block in a frame beside a part of the checkout not asked for' => ['site_block "x" { title: "X", beside: { "checkout-items": "after" }, template: "x.html", assets: ["x.js"]; fn render(settings) { return {} } }', 'ask for it with needs: { checkout: show }'];
        yield 'a frame before the order button' => ['slot "checkout_before_place_order" { template: "x.html", assets: ["x.js"] }', 'no frame shows before the order button'];
        yield 'a frame next to the payment' => ['site_block "x" { title: "X", beside: { "checkout-shipping": "after" }, template: "x.html", assets: ["x.js"]; fn render(settings) { return {} } }', 'no frame stands next to the payment'];
        yield 'a part of an email about nothing' => ['email_part "x" { title: "X"; fn pieces(email) { return [] } }', 'says which emails it is for'];
        yield 'a part of an email about what the shop has not' => ['email_part "x" { about: ["order", "cart"]; fn pieces(email) { return [] } }', 'says which emails it is for'];
        yield 'a part of an email given the customer without asking' => ['email_part "x" { about: ["order", "customer"]; fn pieces(email) { return [] } }', 'ask for it with needs: { customers: read }'];
        yield 'a part of an email that says nothing' => ['email_part "x" { about: "order" }', 'needs "fn pieces(…)"'];
        yield 'an email nobody lets it send' => ['email "x" { title: "X", subject: "Hi", pieces: [{ type: "text", text: "Hi" }] }', 'is sent from the shop\'s address: ask for it with needs: { email: send }'];
        yield 'an email without a subject' => ['email "x" { title: "X", pieces: [{ type: "text", text: "Hi" }] }', 'subject is a text in quotes'];
        yield 'an email that says nothing' => ['email "x" { title: "X", subject: "Hi", pieces: [] }', 'pieces is what it starts with'];
        yield 'an email\'s value named as no name' => ['email "x" { title: "X", values: { "First name": "First name" }, subject: "Hi", pieces: [{ type: "text", text: "Hi" }] }', 'values is a map of texts by name'];
        yield 'an email\'s value named as the shop\'s' => ['email "x" { title: "X", values: { site_name: "Site" }, subject: "Hi", pieces: [{ type: "text", text: "Hi" }] }', '"site_name" names something else of the email already'];
        yield 'a sample of no value' => ['email "x" { title: "X", samples: { name: "Ada" }, subject: "Hi", pieces: [{ type: "text", text: "Hi" }] }', 'it has no value "name"'];
        yield 'an event that does not say what happened' => ['event "x" { values: { customer: customer } }', 'says is what happened'];
        yield 'an event\'s value of no kind' => ['event "x" { says: "Done", values: { customer: person } }', 'values is a map of what it gives'];
        yield 'an event\'s value named as no name' => ['event "x" { says: "Done", values: { "Full name": text } }', 'values is a map of what it gives'];
        yield 'an event with a name too long' => ['extension "loyalty" { name: "L" }
event "a_customer_has_a_hundred_points" { says: "Done" }', 'and up to 30 long'];
        yield 'a rule given the cart without asking' => ['cart_rule "x" { fn check(basket) { return [] } }', 'ask for it with needs: { cart: read }'];
        yield 'an event of the cart heard without asking' => ['on cart_item_removed fn(event) { }', 'ask for it with needs: { cart: read }'];
        yield 'HTML in an email' => ['slot "email_after_order" { template: "x.html" }', 'through an email_part'];
        yield 'a frame on a receipt' => ['slot "receipt_after" { template: "x.html", assets: ["x.js"] }', 'on a receipt'];
        yield 'a frame with nothing to begin as' => ['site_block "x" { title: "X", assets: ["x.js"]; fn render(settings) { return {} } }', 'add template: "….html"'];
        yield 'a theme for what is in the page' => ['page "/x" { template: "x.html", theme: false } fn(request) { return {} }', 'theme is for a frame, which names assets'];
        yield 'a theme that is no yes or no' => ['page "/x" { template: "x.html", assets: ["x.js"], theme: "dark" } fn(request) { return {} }', 'theme is true or false'];
        yield 'a place kept for what is in the page' => ['slot "product_after_details" { template: "x.html", height: 300 }', 'height is for a frame, which names assets'];
        yield 'a place of no size' => ['slot "product_after_details" { template: "x.html", assets: ["x.js"], height: 0 }', 'a whole number from 1 to'];
        yield 'a place as tall as text' => ['slot "product_after_details" { template: "x.html", assets: ["x.js"], height: "300px" }', 'a whole number from 1 to'];
        yield 'something meanwhile from out of its folder' => ['slot "product_after_details" { template: "x.html", assets: ["x.js"], meanwhile: "../x.html" }', 'meanwhile is a path in the extension\'s templates folder'];
        yield 'a frame that holds blocks' => ['site_block "x" { title: "X", inner: true, template: "x.html", assets: ["x.js"]; fn render(settings) { return {} } }', 'a block in a frame holds no blocks of the page'];
        yield 'a block beside one there is not' => ['site_block "x" { title: "X", beside: { "cart-total": "after" }; fn render(settings) { return "" } }', 'the shop has no block "cart-total" to stand beside: did you mean "cart-totals"?'];
        yield 'a block on a side there is not' => ['product_block "x" { title: "X", beside: { "product-price": "inside" }; fn render(product, settings) { return "" } }', 'a block stands "before" or "after" another'];
        yield 'a block beside no name' => ['site_block "x" { title: "X", beside: "cart-totals"; fn render(settings) { return "" } }', 'beside names the shop\'s blocks it stands by, each with a side'];
        yield 'assets that are no list' => ['page "/x" { template: "x.html", assets: "x.js" } fn(request) { return {} }', 'assets is a list of files under assets/'];
        yield 'a template that is no text' => ['slot "product_after_details" { template: 5 }', 'template is a path in the extension\'s templates folder'];
    }

    #[DataProvider('mistakes')]
    public function testAMistakeIsAFinding(string $source, string $message): void
    {
        $findings = array_map(strval(...), new ExtensionDeclarations()->check(Parser::parse($source . "\n")));

        self::assertStringContainsString($message, implode("\n", $findings));
    }

    /** Under a name the shop does not take, a part compiled, was enabled and was never there: a rule that never refused. */
    public function testANameTheShopWouldNotTakeIsAFinding(): void
    {
        $named = static fn(string $declaration): string => implode("\n", array_map(strval(...), new ExtensionDeclarations()->check(Parser::parse("extension \"club\" { needs: { cart: read } }\n" . $declaration . "\n"))));
        $rule = static fn(string $name): string => 'cart_rule "' . $name . '" { fn check(cart) { return [] } }';
        $tool = static fn(string $name): string => 'assistant_tool "' . $name . '" { fn run(input, call) { return {} } }';

        foreach (['adults', str_repeat('a', 40), 'a1_'] as $name) {
            self::assertSame('', $named($rule($name)), $name);
        }
        foreach (['age-check', 'Adults', '1st', 'x_other_total', 'adults\\n', str_repeat('a', 41)] as $name) {
            self::assertStringContainsString('a name is lowercase letters', $named($rule($name)), $name);
        }
        self::assertStringContainsString('up to 35 long', $named('pattern "' . str_repeat('a', 36) . '" { title: "A" }'), 'with the extension\'s id before it');
        self::assertSame('', $named($tool('club_' . str_repeat('a', 59))));
        self::assertStringContainsString('"club_report"', $named($tool('report')));
        self::assertStringContainsString('share their names', $named("product_block \"a\" { fn render(product, settings) { return \"\" } }\nsite_block \"a\" { fn render(settings) { return \"\" } }"));
    }

    public function testWhoMayChangeACartReadsIt(): void
    {
        $source = "extension \"x\" { needs: { cart: change } }\non cart_item_added fn(event) { }\n";

        self::assertSame([], array_map(strval(...), new ExtensionDeclarations()->check(Parser::parse($source))));
    }

    public function testAPackageWrittenAsTheShopReadsItHasNone(): void
    {
        $source = <<<'OCS'
            extension "desk" { name: "Desk", version: "1.0", needs: { orders: [read, write], customers: [read, create], payments: take, http: ["api.desk.example"], assets: serve } }
            settings { key: secret { label: "Key" } }
            payment_gateway "pay" {
              name: "Pay"
              settings { mode: choice { of: ["live", "test"] } }
              fn start(session, settings) { return null }
              fn check(reference, transaction, settings) { return null }
            }
            shipping_method "post" { fn quote(shipment) { return [] } }
            route GET "/tickets/{id}" { who: manager, cache: 60 } fn(request) { return objects.ticket.find(1) }
            page "/desk" { template: "desk.html" } fn(request) { return {} }
            slot "product_after_details" { template: "x.html" } fn(context) { return {} }
            fields on product { colour: text { label: "Colour" } }
            object "ticket" { fields: { subject: text }, index: [subject] }
            on order_placed fn(event) { jobs.push("remind", { order: event.order }) }
            on addon_bookings_made fn(event) { }
            job "remind" fn(payload) { }
            every "daily" fn() { }
            home "desk" { fn tiles() { return [] } }
            test "works" { now: "2026-11-07 10:00" } fn() { assert true }
            fn own(a) { return a }
            OCS;

        self::assertSame([], array_map(strval(...), new ExtensionDeclarations()->check(Parser::parse($source . "\n"))));
    }

    /** The reference is written by hand, for whoever writes an extension: what the shop takes, it names. */
    public function testTheReferenceNamesWhatTheShopTakes(): void
    {
        $missing = [];
        foreach (ExtensionDeclarations::kinds() as $kind => $rules) {
            $text = implode("\n", array_filter(array_keys(ScriptReference::DECLARATIONS), static fn(string $head): bool => preg_match('/(?:^|, )' . $kind . '\b/', $head) === 1));
            foreach (array_diff($rules['props'], ['*']) as $option) {
                if (preg_match('/\b' . $option . '\b/', $text) !== 1) {
                    $missing[] = "{$kind}: {$option}";
                }
            }
            foreach ($rules['functions'] ?? [] as $function => $given) {
                if (preg_match('/fn ' . $function . '\(([^)]*)\)/', $text, $found) !== 1 || ($found[1] === '' ? 0 : substr_count($found[1], ',') + 1) !== $given) {
                    $missing[] = "{$kind}: fn {$function} with {$given}";
                }
            }
        }
        foreach (ExtensionDeclarations::permissions() as $area => $levels) {
            foreach ($levels ?? ['['] as $level) {
                if (array_filter(array_keys(ScriptReference::PERMISSIONS), static fn(string $permission): bool => str_starts_with($permission, "{$area}: {$level}")) === []) {
                    $missing[] = "needs {$area}: {$level}";
                }
            }
        }

        self::assertSame([], $missing);
    }
}
