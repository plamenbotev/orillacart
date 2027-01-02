# Writing an add-on

An add-on is a WordPress plugin that brings OrillaCart something it does not have, such as a payment provider
or a courier. It uses only the classes in the `OrillaCart\Extension` namespace: they are the extension API,
which changes only by adding (see `OrillaCart\Extension\Version`). Every other class of the plugin is internal
and changes without notice. The release build also renames the libraries the plugin ships (Doctrine, Symfony,
even the PSR interfaces), so an add-on never sees them.

An add-on does not join the shop's service container: it makes its own objects, with `new` or a container of its own,
and takes what it needs of the shop from the registry below (["A container of your own"](#a-container-of-your-own)). OrillaCart's own
plugin of script extensions is built so too.

**Start from [`examples/orillacart-bookings`](../examples/orillacart-bookings/README.md)**: a small working plugin that keeps
appointments, and uses the store, a table, routes, a screen, events, jobs and a container of its own. It is tested with
the shop.

Say `Requires Plugins: orillacart` in your plugin's header: WordPress then turns it on only where the shop is on.

## Registering

The shop fires `orillacart_extensions` once per request, the first time it needs something add-ons register
(a price, a cart, checkout, a payment gateway, a shipping method), at the latest on `wp_loaded` (to register the
add-ons' product blocks), and passes the registry. Hook it when your plugin loads, as below, or by the end of
`init`: a callback hooked after the action ran gets nothing in, and the shop logs a warning naming it.

```php
add_action('orillacart_extensions', static function (OrillaCart\Extension\Registry $registry): void {
    $registry->paymentGateway(new Acme\Pay\AcmeGateway($registry->log()));
    $registry->keepsNoPersonalData();
});
```

- Ids are lowercase letters, digits and underscores, up to 40 characters, and unique among their kind: two
  payment gateways cannot share one, a gateway and a shipping method can. The shop's own gateways
  (`cash_on_delivery`, `bank_transfer`, `cheque`, `stripe`, `paypal`) come first; a second registration of a kind with a
  taken id is logged and left out. Prefixing ids with the add-on's name (`acme_express`) keeps them apart from
  other add-ons'.
- An add-on is taken whole or not at all: one that throws while registering is logged with where its callback is,
  and nothing its callback registered is kept; the other add-ons still register. So register everything in one callback.
- **Every callback says what the add-on keeps of people** (version 54): `$registry->personalData(…)` with what gives it out and
  erases it, or `$registry->keepsNoPersonalData()`. One that says neither is left out, and the log says so. See
  [Personal data](#personal-data).
- `$registry->shippingMethod(...)` registers a shipping method the same way; method ids are unique among
  methods. Price adjusters, cart rules, checkout fields and order actions follow (version 2).
- `$registry->version()` is the API's version (`OrillaCart\Extension\Version`): 2 since price adjusters, cart
  rules, checkout fields, order actions and `orders()` came; 4 since export columns; 5 since order fees and
  address checks; 6 since mailing lists; 7 since the answers to product forms on order lines; 8 since filters and
  searches of the orders and products lists, and `products()`; 9 since tax services, order adjusters and
  `orderPrices()`; 10 since e-invoice senders; 11 since gateways naming the account a payment is made in
  (`NamesAccounts`); 12 since mailing lists that delete contacts (`ForgetsSubscribers`); 13 since shipments
  booked but not collected (`Tracking::BOOKED`); 14 since settings the shop manager can test (`TestsSettings`); 19 since the customer's email in a `PaymentSession`;
  20 since figures and "Needs you" lines on the Home screen (`Home\HomeContributor`); 23 since gateways whose
  notifications the shop confirms with them (`ConfirmsNotifications`), `payBy` on `StartPayment` and
  `PaymentSession`, the settings a secret goes with (`Setting::$goesWith`) and `AssistantTool::CHANGES`; 26 since making
  products (`productWriting()`); 27 since making and finding customers (`Customers::create`, `search`) and quoting
  orders (`CreatesOrders::quote`); 28 since site blocks that hold blocks, know where they are and have an editing
  screen (`PlacedSiteBlock`), a block's own kinds of settings (`Setting::BLOCK_TYPES`) and block patterns
  (`blockPattern()`); 29 since the shop's listing as shoppers find it (`catalog()`); 30 since finding orders
  (`Orders::search` with an `OrderQuery`); 39 since classes with attributes (`add()`);
  40 since work in the background (`jobs()`);
  46 since parts of the shop's emails (`emailPart()`);
  64 since emails of the add-on's own that the owner lays out (`ownEmail()`, `Emails::sendOwn()`);
  67 since where the shop's own emails go (`Emails::shopAddress()`);
  69 since emails the owner makes in the add-on (`ownEmailsFrom()`, `Emails::laidOut()`, `layoutUrl()`, `forgetOwn()`);
  70 since the shop's brands (`brands()`);
  73 since who makes the products (`makers()`, `ProductSummary::$safety`);
  75 since delivery only to current subscribers (`Emails::forSubscribers()`);
  50 since whether an id is registered already (`isTaken()`); 51 since objects made one at a time (`inTurn()`);
  41 since routes (`Rest\Route`) and staff rights (`staffRight()`);
  42 since being asked before a change (`Event\Asked`), the events of shipments, returns, invoices and customers,
  `CustomerSummary::$test`, screens in the Shop menu (`adminScreen()`), tables of the add-on's own (`tables()`),
  saving together with the shop (`transactions()`) and personal data (`personalData()`);
  58 since customers sent to a provider by a posted form (`PaymentStart::post()`) and notifications answered with the
  provider's own text (`AnswersNotifications`);
  54 since every add-on says what it keeps of people (`keepsNoPersonalData()`) and takes back jobs by all they were given
  (`Jobs::forgetWith`).
  42 since routes with patterns, files, statuses and redirects (`Rest\Answer`), closed to API keys unless they say `keys: true`,
  made at run time (`route()`) or used by the assistant (`Assistant\Tool`, `assistantText()`).
  42 since a refusal with a code and details (`Rest\Refused`), a public route that counts its callers itself
  (`Route::$countsItself`), a redirect to hosts the add-on names, and a tool that takes a file or runs code (`Tool::$file`,
  `AssistantTool::CODE`).
  42 since an event of the add-on's own as a webhook (`EventDeclaration::$webhook`).
  42 since words of the add-on's own that the owner translates (`words()`).
  42 since the events of shipments, returns, invoices and customers, `CustomerSummary::$test`, and events of the add-on's
  own (`event()`, `events()`).
  42 since facts of the shop and of the page shown (`shop()`, `page()`).
  42 since `Background\GiveUp`, `Job::$shows` and `Job::$keepFailed`, limits (`rateLimit()`, `limits()`), calls to addresses
  somebody typed (`web()`), sealed values (`secrets()`, `holdsSecrets()`) and the rules for settings (`settingRules()`).
  42 since the shop's cleaning of HTML and SVG (`markup()`).
  42 since the parts of the shop by their types, for a container of the add-on's own (`Parts`).
  42 since fields of the add-on's own on products, orders and customers, and objects of its own in the shop's store
  (`store()`).
  42 since `Background\Jobs::forget()`, `Event\Events::declared()` and `Event\OnAddOnEvent::ANY`.
  71 since fields an add-on shares (`RecordField::$shared`, `sharedFields()`) and the customer an event is about
  (`EventDeclaration::$customer`).
- `$registry->log()` writes to the shop's log: debug.log, and its warnings and errors appear to the shop manager
  under Shop → Status → Problems and in Site Health, the same message once with how often it happened. Say what
  to do in them. Never log secrets or card data.
- Call your own provider, whose address you wrote in the code, with the WordPress HTTP API (`wp_remote_post()` and
  friends); an address somebody typed goes through `web()` (below).

## A container of your own

A plugin of more than a few classes may bring a dependency injection container, of any library. The shop's parts become
services of it, so a class asks for `Orders` or `Emails` in its constructor as for a class of the plugin's own.
`Parts::all()` (version 42) names them: each type the registry hands out, and the registry's method that gives it. With
Symfony's container:

```php
use OrillaCart\Extension\{Parts, Registry};

$services->register(Registry::class)->setSynthetic(true)->setPublic(true);
foreach (Parts::all() as $type => $method) {
    $services->register($type, $type)->setFactory([new Reference(Registry::class), $method]);
}

add_action('orillacart_extensions', static function (Registry $registry): void {
    $container = new CompiledServices();              // written when the plugin is released
    $container->set(Registry::class, $registry);
    $registry->add(Appointments::class, static fn(): Appointments => $container->get(Appointments::class));
    $registry->personalData($container->get(BookedPeople::class));
});
```

- **Make a new container in the callback**, each time it is called: on a network every site has a registry of its own.
- **What you declare to get**, the `Store` of `store()` and the `Database` of `tables()`, you put in it as the registry
  answers it.
- **Rename the libraries you ship** under a namespace of your own (PHP-Scoper does it), as the shop does with its own: two
  plugins with one library in two versions break each other.

## The shop and the page shown

Version 42 tells an add-on what the shop's settings say of money and language, and which page a visitor looks at:

```php
$shop = $registry->shop();
$price = $shop->money('12.50');           // "€12.50", as the shop writes prices; escape it in HTML
$fee = round($fee, $shop->decimals());    // no cents in a shop of whole forints
$key = 'acme_' . md5($shop->language() . $shop->shopperCurrency() . $shop->catalogVersion());

add_action('wp_enqueue_scripts', static function () use ($registry): void {
    $page = $registry->page();
    if ($page->isPrivate()) {
        return; // the checkout, the account, a receipt, a withdrawal: no chat or advert there
    }
    wp_enqueue_script('acme-stock', plugins_url('stock.js', __FILE__), [$page::SCRIPT], '1.0', true);
    if ($page->product() !== null) {
        wp_add_inline_script('acme-stock', 'window.acmeProduct = ' . $page->product(), 'before');
    }
});
```

- **`money()`** never converts: say the currency an amount is in when it is not the shop's own. `currency()` is what
  prices are kept in, `shopperCurrency()` what this visitor chose to see and pay.
- **`language()`** is the locale of the page, Polylang's and WPML's included.
- **`historyDays()`** is how long the owner keeps history: delete your own logs after as many days, in a daily
  schedule (below).
- **`catalogVersion()`** changes whenever a product or category shoppers find does. In a cache's key it makes yesterday's
  answer about products a miss.
- **`isReadOnly()`** is whether this request may only look, as with an API key that may only read: change nothing then.
- **`isPrivate()`** is a safeguard, so it also says yes when the shop cannot tell: before WordPress's `wp` action, in the
  admin and in the REST API. `product()` and `category()` are null there.
- **`isCheckout()`** (version 45) is the page that takes an order, for what belongs just there. Print nothing beside the
  payment: the shopper takes it for the shop's.
- **`Page::SCRIPT`** is the handle of the storefront's script and stylesheet, for the dependencies of your own.

## Settings

A gateway lists its settings as `OrillaCart\Extension\Setting`s: text, secret, yes/no, number or choice. The
shop's admin screen shows them, validates their kind, and keeps the values; the gateway receives them as
`OrillaCart\Extension\Settings` (`text()`, `flag()`). Secrets never go back to the browser: the screen shows
only that one is saved, and an empty field keeps it. A secret has up to 8,000 characters, any other setting 2,000. A required setting must be filled before the method can be
turned on.

A secret says which settings tell where it goes or whose it is with `goesWith` (an address, a user name, an
account id): when the manager changes one of those, the saved secret is forgotten unless typed again, so it is
never sent somewhere it was not typed for. `goesWith: []` is for a secret that always goes to the same provider
(the shop's PayPal and Stripe declare theirs); a secret that declares nothing goes with every other setting, so
any change asks for it again.

```php
new Setting('endpoint', 'API address'),
new Setting('username', 'User'),
new Setting('password', 'Password', Setting::SECRET, required: true, goesWith: ['endpoint', 'username']),
```

A gateway or shipping method whose settings can be tried at the provider implements
`OrillaCart\Extension\TestsSettings` (version 14): `test($settings)` returns null when they work, or what is
wrong in words for the shop manager, such as "The courier refused the API key." The Payments and Shipping
screens, and the setup, show a "Test" button for it; the shop asks only when the button is pressed.

## Limits, calls out and secrets of your own

Version 42 gives an add-on the shop's own safeguards, so none has to be written again.

```php
use OrillaCart\Extension\Limit\RateLimit;

add_action('orillacart_extensions', static function (Registry $registry): void {
    $registry->rateLimit(new RateLimit('bookings_code', times: 10, seconds: 600));
    $registry->holdsSecrets(new BookingSecrets());
    $registry->add(Bookings::class, static fn(): Bookings => new Bookings($registry->limits(), $registry->web(), $registry->secrets()));
    $registry->keepsNoPersonalData();
});

// In Bookings: a code tried by a visitor, then the calendar's address the owner typed.
if ($this->limits->hit('bookings_code', $this->limits->visitor()) !== null) {
    throw new Refused('That was a lot at once. Wait a little, then try again.', 429);
}
$key = $this->secrets->open(get_option('bookings_key', '')) ?? '';
$answer = $this->web->send('POST', $address, ['Authorization' => 'Bearer ' . $key, 'Content-Type' => 'application/json'], $json);
```

- **A limit** has a name unique in the shop; an add-on that takes another's is left out. `hit()` counts one more and answers
  null, or the seconds to wait. `visitor()` is whoever sends the request, as the shop's own limits count them; it is a key,
  not an address. Anything else can be counted too, such as `'booking:7'`. The site changes a number with
  `orillacart_rate_limits`, under `addon:bookings_code`.
- **`web()->send()`** is for an address a customer or the owner typed. It calls public addresses over https only, never the
  server itself, its network or its cloud's own services, whatever the name resolves to, and follows no redirect: a 3xx is
  the answer. It reads at most 1 MB (`$answer->whole` is false when it was cut). No answer is `ProviderUnavailable`; what
  cannot be sent is `\InvalidArgumentException`. On a development site (`WP_ENVIRONMENT_TYPE`) local names work, over http too.
- **`secrets()`** seals a key before you save it: `update_option('bookings_key', $secrets->seal($key), false)`. The key it
  is sealed with comes from the salts in `wp-config.php`. **When the salts are changed, or the database is copied to a site
  with others, nothing opens it any more**: `open()` answers null, and the owner has to be asked for it again.
- **`holdsSecrets()`** tells the shop where you keep them. When the shop changes how it makes its key, the old values still
  open for a while; `wp orillacart doctor` counts them and `--fix` seals them again. Yours are among them only if you say so:

```php
final class BookingSecrets implements OrillaCart\Extension\Security\HoldsSecrets
{
    public function id(): string { return 'bookings'; }
    public function sealed(): array { return array_filter(['key' => (string) get_option('bookings_key', '')]); }
    public function replace(array $sealed): void { update_option('bookings_key', $sealed['key'], false); }
}
```

- **`isTaken('cartRule', $id)`** says whether an id is registered already (since version 50). The shop keeps the first part of
  an id and leaves the next one out, with a line in the log; only a cart rule is asked all the same, as it is there to
  refuse. It is for an add-on that registers parts others wrote.
- **`savedSettings()`** forgets what the shop keeps for a gateway, a courier or a mailing list. It is for an add-on that brings those of
  others, as OrillaCart Extensions does: each says whose its settings are (`SettingsHolder`), the shop gives them (a
  mailing list its sign-ups) to that one alone, and `forget($holder)` removes them and switches the payment method, carrier or list off when that one goes.
- **`settingRules()`** is what the shop does with a gateway's settings, for a screen of your own: `accept($fields, $saved,
  $sent, 'Acme Bookings')` gives the settings to keep, or throws `\InvalidArgumentException` with words for the person;
  a secret left empty stays, and is forgotten when where it goes changes (`goesWith`, above). `$settings->missing($fields)`
  is the first required one without a value, and `shown($fields, $saved)` what a screen may show: never a secret, only that
  one is saved.

## HTML and SVG from others

An add-on that shows HTML it did not write (a supplier's text, a customer's, a template the owner may change) has it cleaned
as the shop cleans its script extensions' (version 42). What is known to show something stays; anything else goes.

```php
$markup = $registry->markup('bookings');

echo $markup->html($supplier->description);        // from elsewhere: what a post may hold
echo $markup->template($owner->confirmationPage);  // of your own or the owner's making: fields, drawings and data scripts too

foreach ($markup->takenOut($typed) as $gone) {     // for the editor, by line
    printf('<li>%d: %s</li>', $gone->line, esc_html($gone->why));
}

$logo = $markup->svg($uploaded);
if ($logo->svg === null) {
    throw new Refused($logo->takenOut[0]->why, 422);
}
file_put_contents($path, $logo->svg);              // what was checked, never the file it was read from
```

- **Where it leads:** `$markup->within(fn() => $sites)` cleans the same way, and keeps a link, a picture or a film only when
  it is of the shop's own site or of one of the hosts the function answers (version 47). Use it for what you show to
  customers: a picture of another site tells it who looks.
- **The id** is whose HTML it is. Of ids, field names and data attributes only `x-bookings-…` and `data-x-bookings-…` stay,
  which no other script or form reads.
- **`takenOut()`** says what `template()` takes out, and why. It reads the text tag by tag, so it is a help while writing;
  an empty list does not mean the HTML is safe to print as it is. Print only what `html()` or `template()` gave.
- **`svg()`** refuses a picture that does more than draw (a script, a link, a style sheet) and leaves out attributes that do
  not draw or that point outside it; `takenOut` says which.

## Payment gateways

Implement `OrillaCart\Extension\Payment\PaymentGateway`:

| method | |
|---|---|
| `id()`, `defaultName()` | the shop renames the method as it likes |
| `settings()` | see above |
| `notReady($settings, $currency, $decimals)` | why checkout may not offer it (credentials missing, currency or its decimals not taken), or null |
| `start($session, $settings)` | `PaymentStart::offline()` (the order waits on hold for the money), or `PaymentStart::redirect($url, $reference)` to send the customer to the provider (an https URL; any other fails the payment and the customer is told the method is unavailable); `PaymentStart::post($url, $fields, $reference)` (since version 58) is for a provider that takes customers only by a form posted from their browser: the shop shows a page of its own that posts the fields, in their order, and works for an hour. `$reference` is the provider's id of the payment. The provider's ids (a payment's reference, a transaction's, a refund's, a notification's) are at most 100 characters: a longer one is refused and nothing is recorded |

Throw `ProviderUnavailable` when the provider cannot be reached or refuses; the customer sees a general message,
the order is cancelled (its stock and coupon uses go back), and the customer keeps the cart to try again.

The session gives the payment id, the order number, the amount and currency, and for providers that show or
protect them the order's `items`, a `breakdown` (item total, tax, shipping, discount and, since version 5,
handling: the order's fees) and `shipTo`, the address the goods go to (null for a pickup point or nothing that ships). The items and breakdown come only when they
add up exactly to the amount; leave them out of the provider's request otherwise. Since version 19 it also gives
the customer's `email`, for a provider that sends its own receipt or fills in its form. Since version 57 it gives
`includedTax` where the shop's prices include tax: a ready sentence such as "Including VAT (20%): €1.72" for the
provider's page. The breakdown's `tax` is 0 then, so show the sentence as text and never as a line, which would
charge the tax twice.

A gateway that sends customers away also implements `HandlesReturns`. The session carries the shop's
`returnUrl` and `cancelUrl`; the provider sends the customer back there.

- `reference($return)` reads which payment the return is about from its query string.
- `returned($reference, $return, $settings)` says how it stands: `PaymentOutcome::completed()`, `held()`,
  `failed()`, `cancelled()` or `pending()` when it cannot tell yet. The shop asks only while the payment is open,
  so a customer coming back twice does not reach the provider twice. The customer then sees the receipt.
- A provider may also send the customer back with a posted form. The shop sends the browser on to the same address by
  a link and leaves the form's fields: the address, signed by the shop, says which payment it is.

A gateway whose provider calls back implements `HandlesNotifications`. The admin screen shows the address
(`/wp-json/orillacart/v1/payments/{id}/webhook`, also in the session as `notificationUrl`).

- `notified($notification, $settings)` must first check that the provider sent it (a signature with a shared
  secret, or asking the provider) and throw `InvalidNotification` otherwise. Then it returns the outcome for the
  payment it names, or null for anything else.
- A gateway whose notifications make it act at the provider (capturing a payment the customer approved, say)
  also implements `NamesNotifiedPayments` (version 3): `paymentReference($notification)` reads which payment the
  notification is about, without checking it. The shop calls `notified()` only for payments it started, so a
  provider account shared with another site never captures that site's money here. Return null for
  notifications about no payment the shop started, such as refunds made at the provider's site.
- A gateway whose notifications carry the provider's event id implements `NamesNotifiedEvents`:
  `eventId($notification)` reads it, and the shop handles each event once (kept a month). An id longer than 100
  characters refuses the notification before anything is asked or changed: return it whole, never cut, so two
  events are never taken for one.
- A refund outcome passes the shop's own id of a refund it asked for, as the provider echoes it
  (`PaymentOutcome::refunded(…, request: $id)`, the `RefundRequest->id` sent): the shop recognises its refund by
  it, never by the amount. A notification the gateway refuses is answered 400; one it cannot confirm because the
  provider is unavailable is answered 503 with `Retry-After`, so the provider sends it again.

- A gateway whose provider takes a notification for received only with a text of its own, such as `OK`, implements
  `AnswersNotifications` (version 58): `notificationAnswer()` gives that text, one line of up to 200 plain characters,
  sent as plain text. An error is answered as for any gateway.

The shop settles each payment once; later returns and notifications change nothing. A completed outcome whose
amount or currency is not the order's is held for the shop to look at instead of completing the order. The order's
amount is what it asks when the money comes: a payment that began before the shop changed the order's items, and
no longer covers what the order asks, does not pay it.

A gateway whose provider can give money back implements `RefundsPayments`; the order screen then offers
"Refund through …" on paid orders. For other gateways the shop records refunds it made itself.

- `refund($request, $settings)` refunds `$request->amount` of the payment, found by its `reference` or
  `transactionId` (as the outcome gave them). Return `RefundResult::done($providerId)`, or `pending()` when the
  provider finishes it later. Throw `RefundRefused` with the reason only when the provider says no: the refund
  fails, for good. Throw `ProviderUnavailable` when it does not answer, is busy, or is still working on the same
  id (an HTTP 409 for the idempotency key): the refund then waits, and the shop tries it again with the same
  `$request->id`. Pass that id to the provider as its idempotency key, so a retry never refunds twice. Sort the
  provider's answers in one place of the gateway, so every call reads them alike.
- A refund made at the provider's own site reaches the shop as a notification: return
  `PaymentOutcome::refunded($reference, $refundId, $amount, $currency, $transactionId)`. The shop records it once
  per `$refundId`, and recognises its own refunds by that id. Say the currency: one other than the payment's is
  not recorded, and the shop is asked to look, as with a refund larger than what is left. A refund the provider accepted with `pending()` is
  recorded on the order (stock back, the customer's email) only once it is done: return the same `refunded()`
  outcome when the provider tells of it.
- When the money of a paid order is in question (reversed, disputed, a chargeback), return
  `PaymentOutcome::disputed($reference, $reason, $transactionId)` (version 3): the order keeps its status, is
  flagged "Needs attention" with the reason, and the shop is emailed.

Version 3 lets the shop ask the provider itself, every hour, so payments settle even when a notification is lost:

- `ChecksPayments::check($reference, $transactionId, $settings)` says how a payment stands that the shop heard
  nothing final of for a quarter of an hour (held for review, or a customer who never came back). Take the
  money of an approved payment here as on its notification.
- `ChecksRefunds::checkRefund($reference, $settings)` says how a refund accepted with `pending()` stands:
  `RefundResult::done()`, `pending()` while it waits, or throw `RefundRefused` when the provider gave up on it
  (the refund fails and the order is flagged for the shop).

Version 36 lets the shop find a refund whose answer never came, as a provider keeps an idempotency key for a while
only (Stripe a day):

- `FindsRefunds::findRefund($request, $settings)` looks for the refund the provider made under the shop's
  `$request->id` (sent with it, as metadata or a custom id): `RefundResult::done()` or `pending()` for it, null
  when the provider made none, or `RefundRefused` when it gave up on it. The shop asks before it sends a refund
  again 20 hours after it was first sent, and every hour for refunds waiting a quarter of an hour or more. A
  gateway without it cannot have such a refund sent again after 20 hours: the shop manager is told to check at
  the provider and give it up.

Version 34 lets the shop close a payment the customer left open before the order is paid again:

- `ClosesPayments::close($reference, $settings)` answers true when the payment can take no money now (closed at
  the provider, run out, or never paid) and false when it was paid or its money may be on its way. An order has
  one payment the customer may still finish: before "Pay now" starts another, the shop closes the earlier ones,
  and starts none while one answers false or the provider cannot be asked (throw `ProviderUnavailable`). A provider
  that charges on its own page closes the session there; where the shop takes the money (a capture), say only
  whether anything was taken, since the shop never takes money for a payment it closed. Without it, a customer who
  left a payment open and pays again may pay twice, and the order is flagged for the shop to give one back.

When the shop cannot keep the form of a `PaymentStart::post()`, the customer is not sent on: the payment is marked
failed and the customer is told to try again, as when `start()` throws `ProviderUnavailable`.

A gateway whose settings can point at different accounts or modes of the provider (a sandbox and live, another
app) implements `NamesAccounts` (version 11): `account($settings)` names the one they point at. Each payment
keeps it; while the settings point elsewhere the shop does not ask about the payment, take its notifications,
or refund through it (the shop manager is told to switch back, or to refund at the provider), so switching to
the sandbox and back never cancels an order the other mode does not know.

How the shop reads outcomes, whatever the gateway: a customer who comes back through the cancel address ends the
payment but not the order, which may still be paid (the time the shop gives unpaid orders cancels it); and once
an order started another payment (paid another way through "Pay now"), what an earlier one says moves the order
only when it is money: an earlier payment completing on an order already paid flags it "Needs attention". Such a
second payment is surplus: refunds from the order are given back from the payment that paid it (the one of the
transaction the order was marked paid with), and a refund of the surplus payment, made at the provider, is
recorded against that payment and leaves the order as it is.

`tests/Fixtures/Extension/TestPayGateway.php` is a complete example, and the shop's PayPal gateway
(`src/Payment/Application/PayPal/PayPalGateway.php`) is built the same way.

## Shipping methods

A shipping method prices a courier's own services, such as DPD's. The shop manager makes a carrier, chooses
the method under "Prices from" and fills in its settings; the carrier keeps its name and place at checkout,
and the method's services are its options. Implement `OrillaCart\Extension\Shipping\ShippingMethod`:

| method | |
|---|---|
| `id()`, `name()` | |
| `settings()` | as for gateways; the carrier keeps the values |
| `isReady($settings)` | whether it can quote; checkout skips the carrier otherwise |
| `quote($shipment, $settings)` | the services that can ship the parcel: `new Rate($code, $name, $price, $deliveryDays)`, prices before tax in the shipment's currency; none when the courier does not serve the address |

The `Shipment` carries the destination (country, state, postcode), the items with their weight and sizes in
the shop's units (`weightUnit`, `dimensionUnit`), the subtotal and the currency; `weight('kg')` adds up the
items in the unit asked for, `dimensionalWeight('kg', 5000)` is what their size weighs to a courier, and
`length($item->length, 'cm')` converts a side (`Units` has the factors). Service codes must stay the same between quotes: checkout names an option "carrier:5:express", prices
it again when the order is placed, and keeps that name with the order.

- The shop keeps a quote for ten minutes per parcel and settings, so a customer filling in the form does not
  call the courier on every change.
- Throw `ProviderUnavailable` when the courier cannot be asked: checkout leaves the carrier out, logs it, and
  offers the others. The carrier stays out for a minute for that parcel before the courier is asked again.
- Whether the method's prices are taxed, and by which tax group, is the carrier's setting.

`tests/Fixtures/Extension/TestShipMethod.php` is a complete example.

### Pickup points

A service that delivers to an office or locker returns its rate with `toPickupPoint: true`, and the method
implements `OffersPickupPoints`: `pickupPoints($query, $settings)` lists the points for the service near the
address (`PickupQuery`: service, country, postcode, city), as `PickupPoint`s with a stable id, a name, an
address and opening hours. Checkout lists them under the service and will not place the order without one; the
order keeps the point's id, name and address, and its shipment goes there. The shop keeps the list for an hour.

### Shipments, labels and tracking

A method that books shipments implements `CreatesShipments`. The order screen then offers "Book with …" for
orders shipped by the carrier's services:

- `createShipment($request, $settings)` books it. The `ShipmentRequest` has the reference ("Order #1042"),
  the service, the recipient and address, the pickup point, the contents as a `Shipment`, the number of
  parcels, the declared value (what the customer paid for the items in this shipment, tax included) and, for an
  unpaid cash-on-delivery order, the amount the courier collects.
  Since version 74 its `customs` says what to declare, and is null for a parcel that crosses no customs border. The
  `CustomsDeclaration` has the import scheme the order was sold under and the shop's number there, the currency, the
  weight unit and the goods. Each `CustomsGoods` has the quantity, the description in English, the customs (HS) code of
  6 to 10 digits (send as many as the declaration takes), the country it was made in, the value of one and of them all
  before tax, the weight of one, and the numbers customs asks for: `sellerNumber`, `partNumber` and `barcode`, or
  `noBarcode` where the shop says that none exists. A bundle is the products in it. What the shop did not fill in is
  null: refuse with `ShipmentRefused` what the courier would refuse, naming the product. Whoever has the scheme's
  number can send parcels in the shop's name: pass it to the courier, and do not store or log it.
  Return a `BookedShipment` with the courier's number and the tracking link, and since version 5 each parcel's
  own number when the courier gives them (`parcels`). Throw `ShipmentRefused` (since version 37) with the
  courier's reason when it answered that it will not book it: the shop manager sees it, and the items are free
  to book again. Throw `ProviderUnavailable` only when the courier could not be reached or its answer is not
  known (a timeout, an error): it may have booked the shipment, so the shop keeps it as "not answered" with its
  items held, and its order says to check with the courier before booking them again; the shop manager cancels
  it there once nothing was booked. Any other failure counts as not answered too.
- An order may go in several shipments: the shop chooses which items each carries, and the `Shipment` holds
  only those. The amount to collect comes with the first shipment of the order only.
- `label($number, $settings)` returns the `Label` (a PDF, usually) the shop prints. A PDF, PNG, GIF or JPEG
  opens to print; any other type (ZPL, HTML, SVG) reaches the admin as `application/octet-stream` and is
  downloaded.
- `cancelShipment($number, $settings)` cancels one the courier has not picked up; throw when it cannot.

A method that implements `TracksShipments` is asked every hour where the shipments on their way are:
`track($number, $settings)` returns a `Tracking` (booked, on the way, delivered or returned, with the courier's
words). Booked (version 13) is for a shipment the courier has not collected yet: the order waits and the shop can
still cancel it; a method that cannot tell says on the way only once the courier has it. The order ships once everything is on its way, and completes once every shipment was delivered. The
receipt and the emails show every shipment with its tracking link, what it carries and its parcels' numbers.
A parcel's number is up to 64 printable characters (letters, digits, punctuation, signs and spaces; no line
breaks); the Orders screen's search finds an order by a shipment's or a parcel's number, letter case aside.
Shipments the shop sent itself (with a courier it has no add-on for, entering each parcel's tracking number)
are never asked about: the shop says when they arrived.

## Prices

`OrillaCart\Extension\Pricing\PriceAdjuster` changes what a product costs: a wholesale price list, a surcharge,
prices from an ERP. `adjust(PriceQuery $query)` gets the product (and variation), the quantity, the customer (null
for a guest), the currency, the regular price and the price so far: after the shop's own price rules and the
adjusters registered before. Return another unit price as a decimal string, or null to keep it. Option prices,
bundle pricing and tax apply on top, so the product page, listings, cart, checkout and order editing all show
and charge it. An answer below zero is zero; one that is not a number, or an adjuster that throws, is logged and
skipped, and an order placed with the price unadjusted says so in a note for the shop. An adjuster the shop
cannot do without also implements `OrillaCart\Extension\FailsClosed`: when it fails, checkout (and the order the
shop makes by hand) refuses the order with `orillacart_prices_unavailable` and asks to try again in a moment. Home and Status
tell the shop manager while any add-on's failure refuses orders: a price or order adjuster, a fee, a tax service, a
cart rule, a checkout field's check or an address check.

The search index sorts and filters by the price a guest sees (`customerId` null). An adjuster whose answer
changes with time, not only with the product, quantity and customer, has to have the products reindexed then.

### Order prices

A price adjuster prices one product. `OrillaCart\Extension\Pricing\OrderAdjuster` (version 9, registered with
`$registry->orderAdjuster()`) prices the order as a whole: a loyalty discount on the basket, a price agreed with
a business customer, a handling surcharge. `adjust(AdjustmentQuery $query)` gets the order's items
(`AdjustedLine`: product, variation, name, quantity and what the line costs after its coupons, before tax), the
currency, the customer, when the shop edits an order its number, and from API 21 `fields`: the answers given so
far to checkout's questions, by field id (a ticked box is "1", an unticked one absent), so a "use my points" box
of your own `CheckoutField` can switch a discount on; the checkout prices the order again when a box or choice changes.
Return `Adjustment`s: a label the
customer and the invoice show, an amount below zero to lower the price, the line's index or null for the whole
order (spread over its items, rounded so the shares add up), and a reason for the shop's records. The order
keeps each one with your adjuster's id (kind `adjuster`), and its tax is worked out on what is left, so it is
filed right. Whenever the shop prices the order again (its items changed, or another change was made), your
adjuster is asked again and its answer replaces what it said before; the shop cannot take it off by hand.
Priced again, `fields` are what the form sent, as at checkout. An order taken before 20 December 2026 kept only the
words of its answers, as does an answer the shop corrected: for your `CheckoutField` still registered, a ticked box
("Yes") is read as "1" and a choice's label as its value; any other answer is its words.

An adjustment given for something the customer has with you (points, a balance) is taken when the order is placed, in
its transaction: `#[Asked(Question::PlaceOrder)]` on a method that reads the order, finds its own adjustments and takes
what they were for, or answers why the order cannot be placed. Take it with a conditional update, or with
`Store::increment()` and a look at what is left: two orders placed at once both saw the whole balance. Heard of later,
in `OnEvent(ShopEvent::OrderPlaced)`, the order stands already.

An adjustment that takes off more than its line costs refuses checkout with `orillacart_invalid_price_change`;
an adjuster that throws, or answers with something that is not a number, is logged and skipped, unless it
implements `FailsClosed`.

`$registry->orderPrices()->adjust($number, $source, $label, $amount, $line, $reason)` changes the price of an
order later, such as when an ERP agrees a discount on an order waiting for a bank transfer. Only orders on
hold change: a paid order keeps its prices, and money goes back by refunds. The order is priced again, its
taxes with it, and its history says who changed it. Such a change (kind `add_on`) stays as it was made when the
order is priced again, and two alike stay two. The shop manager does the same on the order screen, and can take
off the shop's and add-ons' changes there.

## Cart rules

`OrillaCart\Extension\Cart\CartRule::check(CheckedCart $cart)` sees the cart (the customer, and each line's
product, variation, SKU, name, quantity and unit price) and returns refusals:
`CartRefusal::line($line->id, 'At most 3 to an order.')` or `CartRefusal::cart('…')`, worded for the customer.

- Adding an item, or raising its quantity, is refused with the message when a refusal names that line. A line
  being added has the id 0. The rule sees the cart as it would be after the change, priced as the cart prices
  it: prices by quantity count every line of the product, the changed one in its new quantity, and a line's
  unit price includes what its form's answers add.
- The cart shows every refusal, and cannot be checked out until the customer changes it; checkout refuses the
  order too.
- A rule that throws is logged and left out. One the shop cannot do without (an age check, a licence, an export
  limit) also implements `OrillaCart\Extension\FailsClosed`: when it throws, the cart shows "Your cart cannot be
  checked right now. Try again in a moment." as a refusal of the whole cart, nothing can be added to it, and
  checkout refuses the order, until the rule answers again.

## Cart line types

`OrillaCart\Extension\Cart\CartLineType` keeps lines in the cart for what it holds: a deposit for each bottle, a
sample with every order. Register one with `$registry->cartLineType($type)` (API 18).

```php
final class BottleDeposit implements CartLineType
{
    public function id(): string { return 'bottle_deposit'; }
    public function label(): string { return __('Deposit', 'acme'); }
    public function removable(): bool { return false; }

    public function lines(CheckedCart $cart): array
    {
        $bottles = array_sum(array_map(fn(CheckedLine $line): int => $this->isBottle($line) ? $line->quantity : 0, $cart->lines));

        return $bottles === 0 ? [] : [new KeptCharge(__('Bottle deposit', 'acme'), '0.25', $bottles, forProductIds: $this->bottleIds())];
    }
}
```

- `lines()` sees the shopper's own lines (not the type's, nor items discounts give) and returns what the type keeps
  now, each of two kinds:
  - `KeptCharge`: a price of its own with no product, so much each in the shop's currency as its prices are (with
    tax or without), how many, and how it is taxed (`taxable`, `taxGroupId`; the shop's default group for none).
    A type's charges are told apart by their labels. No coupon takes anything off them. `forProductIds` names the
    products a charge is for: when some of them go back, their share of it goes back with them (6 deposits for 6
    bottles, 2 bottles returned: 2 deposits), on a customer's return and as the shop's refund suggests; none for a
    charge on the whole order.
  - `KeptItem`: a catalog product for sale, with its options (a variation's for a product with variations) and how
    many, priced as the catalog prices it.
- The cart is kept in step whenever it changes: lines added, changed and removed.
- The lines are priced as the catalog prices them, with the type's label beside them, and their quantity is the
  type's. A type that is `removable()` lets the shopper remove its lines; the cart then keeps none of the type
  until it keeps nothing, or the shopper asks for them again (`POST /cart/given/add_on:<id>`).
- Placed, a product is an order line of type `add_on` (`OrderLine::$type` and `$addOnType` say so), whose tax,
  stock, refunds and reports are an item's; a charge is a charge line, taxed by its group, refunded by quantity,
  listed with the order's fees ("Bottle deposit × 6").
- A type that throws is logged, and keeps its lines as they are.

## Checkout fields

`OrillaCart\Extension\Checkout\CheckoutField` asks the customer something at checkout:

```php
$registry->checkoutField(new CheckoutField('vat_number', 'VAT number', check: new Acme\Vies\VatCheck()));
$registry->checkoutField(new CheckoutField('terms', 'I accept the terms', CheckoutField::CHECKBOX, CheckoutField::ORDER, required: true));
```

- Kinds: `TEXT`, `TEXTAREA`, `CHECKBOX` (required means ticked), `CHOICE` (with `choices`, value => label).
- Sections: `BILLING` (after the billing address), `SHIPPING` (after the shipping address, only for orders that
  ship), `ORDER` (after the order's note). `help` shows under the field; `longest` caps its length.
- The shop checks what the field says; a `FieldCheck` checks the rest (`check($answer, FieldContext)` with the
  email, the countries and the customer) and returns the message to show next to the field, or null. A check that
  throws is logged and the answer taken, with a note on the order for the shop; one that implements `FailsClosed`
  refuses the answer instead, asking to try again in a moment.
- The order keeps each answer with the label it had: a choice by its label, a ticked box as "Yes". The receipt,
  the emails and the order screen show them, the order screen corrects them, and `OrderSummary::$fields` gives
  them to add-ons by field id. Orders the shop makes by hand do not ask them.
- The shop's own checkout forms (Shop → Forms) are asked after add-ons' fields and checked the same way. Their ids
  are `f<form id>_<key>`; an add-on's id must not start that way.

## Order fees

Version 5 lets an add-on charge a fee on orders: a surcharge for a bulky order, insurance, a delivery that
needs a crane. `OrillaCart\Extension\Checkout\OrderFee::fee(FeeQuery $query)` sees the order as checkout has it
(its items, the subtotal less discounts, shipping, the way to ship and to pay chosen, where it goes, the
customer and the currency) and returns a `Fee` or null:

```php
if ($registry->version() >= 5) {
    $registry->orderFee(new class implements OrillaCart\Extension\Checkout\OrderFee {
        public function id(): string { return 'bulky'; }
        public function fee(OrillaCart\Extension\Checkout\FeeQuery $query): ?OrillaCart\Extension\Checkout\Fee
        {
            $items = array_sum(array_map(static fn($item): int => $item->quantity, $query->items));

            return $items > 10 ? new OrillaCart\Extension\Checkout\Fee(__('Bulky order', 'my-add-on'), '4.50') : null;
        }
    });
}
```

- The amount is as the shop's prices are: before tax, or including it when the shop's prices include tax. A fee
  is taxed as an item of its tax group is (`taxGroupId`, null for the shop's default), unless `taxable` is false.
  Zero or less is no fee.
- The shop's own fee for a way to pay (Payments → the method → Fee) comes first, then the add-ons', in the order
  they were registered. Checkout, the order the shop takes by hand, and editing an order on hold price them all.
- The cart page lists the fees with its estimated total; one made with `asLine: true` (API 18) is shown as a line
  of its own beside the items instead.
- The order keeps each fee with its label; the receipt, the emails, the invoice and the order screen show them,
  `OrderSummary::$fees` gives them to add-ons (amount by label), and a payment gateway finds them as the
  `handling` of the `PaymentBreakdown`.
- A fee that throws, or answers what is not a label and an amount, is logged and left out, and an order placed
  without it says so in a note for the shop. One that implements `OrillaCart\Extension\FailsClosed` refuses the
  order instead, asking the customer to try again in a moment.

## Order actions and reading orders

`OrillaCart\Extension\Order\OrderAction` puts a button on the order screen ("Send to the accounting system").
`isAvailable(OrderSummary)` says whether the order offers it; `run(OrderSummary)` does it and returns what it did,
which the order's history records with the button's label. Throw `ProviderUnavailable` when it could not: the
shop manager sees the message and nothing is recorded.

`$registry->emails()->shopAddress()` is where the shop's own emails go (version 67): write there what the owner should know.

`$registry->emails()->check(…)`, with what `send()` takes, throws what is wrong with an email and sends none (version 42).
An email goes in the site's language unless you name the reader's as `language:` (version 61), such as an order's
`$order->language`. That is what the shop's layout says; write your subject and body in it with
`$registry->shop()->inLanguage('de_DE', fn() => …)`, where `words()` and `__()` answer in that language.

From API 22, `$registry->products()->find($id)` gives a `ProductSummary` (today's price, sale, stock,
variations), `$registry->customers()->find($id)` a `CustomerSummary`, `$registry->emails()->send($to, $subject,
$html)` sends in the shop's layout, and `$registry->orderCreation()->create(new NewOrderRequest(…))` places an
order as the shop does by hand.

From API 75, use `$registry->emails()->forSubscribers()` for messages that require a current newsletter subscription.
The returned copy checks the recipient before each `send()` or `sendOwn()` delivery attempt. Other mail, such as a
receipt to the same address, is independent. A direct send returns false without a subscription. In a transaction,
true means queued. The worker checks the subscription on every attempt, including retries after a transport refusal.
A missing, pending or withdrawn subscription ends delivery without a sent mark.

To reconcile your records for a queued message, use `forSubscribers('acme_skipped', [$messageId])`. The shop
queues your registered job in the same transaction that discards the email. Pass up to 16 integer ids or nulls.
As with other jobs, make it safe to run twice. No address or message is added to the job. Messages queued before
this API carry no condition. This option is available to PHP add-ons only. OrillaScript has no corresponding call.

`$registry->orders()->find($number)` gives an `OrderSummary`: number, status, dates, email, customer,
addresses, lines, totals, refunds, currency, payment, shipping, the customer's note and the field answers, and
from API 35 `source`: where it came from when not from the shop's own pages, such as `agent:assistant.example`
for an order a shopper's AI agent prepared. From API 59 it has the `language` it was placed in and, when it was priced
in another currency than the shop's, `shopCurrency` and `exchangeRate` (its amounts divided by the rate are in the shop's
currency); a `ProductSummary` has `categoryIds` and `brandIds`, each with every one above it. From API 66 `erased` says that
its customer asked to be forgotten: the shop tells of that as of any change (`order_changed`), and the email and names it
then has are nobody's, so keep no person for it. Each
`OrderLine` has, from API 7, `personalisation`: the answers to the shop's product forms (an engraving, a file by
its name), each with its label and what it added to an item, and from API 21 `adjustments`: the changes to its
price after its unit price as the order keeps them (kind, source, label, amount, scope, reason), so an adjuster
can read back what it took off a placed order. From API 30, `$registry->orders()->search(new OrderQuery(statuses:
['processing'], placedFrom: $since, limit: 50))` gives the orders found, newest first: by statuses, text (a
number, part of an email, name, address or SKU), customer, when placed, payment state and test orders (left out
unless `test` is null or true), at most 100 a page; `before:` the last number of a page gives the next. A status
or payment state the shop does not have is an `InvalidArgumentException`. Use it
from the `orillacart_order_…` actions listed below, which pass only the number; keep the registry the
`orillacart_extensions` action gave you.

## Making products

From API 26 an add-on makes and changes the shop's products as its import does: a catalogue kept in step with a
supplier or an ERP, a product made for a quote, a test's own product (design 69).

```php
use OrillaCart\Extension\Catalog\AttributeDraft;
use OrillaCart\Extension\Catalog\ProductDraft;
use OrillaCart\Extension\Catalog\VariationDraft;

$products = $registry->productWriting();
$mug = $products->create(new ProductDraft(
    name: 'Stoneware mug',
    price: '12.50',
    sku: 'MUG-1',
    categories: ['Kitchen > Mugs'],
    stock: 20,
    attributes: [new AttributeDraft('Colour', ['Sand', 'Slate'], required: true)],
));
$slate = $products->addVariation($mug->id, new VariationDraft(['Colour' => 'Slate'], price: '13.50', stock: 5));
$products->change($mug->id, new ProductDraft(salePrice: '9.90'));
$products->publish($mug->id);
```

`create()` makes a draft, seen by nobody but the shop, until `publish()`; `unpublish()` takes it back and `trash()`
moves it to the trash. A `ProductDraft` gives what it sets and leaves the rest null: on `change()` it stays as it
is. Every value is checked as an import's cell is (amounts as decimal strings, a SKU no other product has, a type
the shop has), and a refused call changes nothing; the refusal is an `\InvalidArgumentException` saying why.
Categories are paths, made with their parents where missing; `stock` is the level in the shop's first stockroom,
`stockrooms` levels by id. `attributes` are the product's own and replace those it had, and `attributeSetIds` the
sets whose attributes it offers; an attribute or option named as one there is keeps its id, so variations and
placed orders that name it stay right. Descriptions take the HTML a post may hold, cleaned as for an author without
unfiltered HTML, whoever's request runs the add-on. The `ProductSummary` answered has, from API 26, `published` and
`attributes` (every attribute the product offers, with its options' ids).

`$registry->products()->search(sku: 'MUG-1')` finds products by SKU (a variation's finds its product), words in the
name or a category, drafts too, newest first. `$registry->attributeSets()` reads (`all()`) and saves (`save($id,
$name, $attributes, $active)`, a null id making one) attribute sets, keeping ids the same way, and
`$registry->categories()` lists the categories by path (`all()`) and answers one's id, made where missing
(`ensure('Kitchen > Mugs')`). In a path a name's own `>`, `|` or backslash is written `\>`, `\|` or `\\`, as the
products file writes them; a tag with a `|` is one tag. `$registry->brands()` lists the brands the same way (version 70); a
product's are `ProductSummary::$brandIds`.

Who made a product and its warnings are in `ProductSummary::$safety` (version 73), as its page shows them: a feed or a
marketplace asks for them too. `$registry->makers()` lists the companies it names by id, and adds and changes them.
`ProductDraft` takes `makerId`, `responsibleId`, `safetyExemption` and `safetyWarnings`. Where the owner asks for a
maker before a product is published, `publish()` refuses one without, with `\InvalidArgumentException`.

What customs asks of a product (version 74) is `barcode`, `partNumber`, `noBarcode`, `customsCode`, `originCountry` and
`customsDescription` of a `ProductDraft`, and a variation's own `barcode` and `partNumber` of a `VariationDraft`; `""`
takes one off. A barcode whose last digit does not fit is refused. A `ProductSummary` and its variations give them back,
the customs details as `customs`.

## Listing products for shoppers

From API 29 `$registry->catalog()` lists the shop's products as the shop page does, for a landing page or a way to
browse of the add-on's own: the same search index, filters and counts, sorts and pages, and the shop's cards. It
gives only what is on sale and not behind a password, in the shopper's language and currency, priced as the shop
shows prices to them.

```php
use OrillaCart\Extension\Catalog\CatalogQuery;

if ($registry->version() >= 29) {
    $page = $registry->catalog()->list(new CatalogQuery(categoryId: 12, filters: ['colour' => ['red']], sort: 'price_asc', page: 2, perPage: 12, facets: true));
    foreach ($page->products as $product) {
        // $product->url, ->image, ->price (as shown, with tax or not: ->withTax), ->regularPrice while a sale runs
    }
    // $page->total, ->pages; $page->facets: each CatalogFacet's values with their counts; ->cards with cards: true
}
```

## Changing the shopper's cart

From API 45 `$registry->shopperCart()` is the cart of the shopper whose page calls one of your routes. It is changed as
the shop's own buttons change it: at the catalog's price, with the stock and every add-on's cart rules checked.

```php
use OrillaCart\Extension\Cart\CartRefused;
use OrillaCart\Extension\Rest\Refused;

$registry->route(new Route('POST', '/wrap', Access::Anyone), static function (Request $request) use ($registry, $paper): array {
    try {
        $cart = $registry->shopperCart()->add($paper);       // change($lineId, $quantity) too; 0 takes the line out
    } catch (CartRefused $e) {
        throw new Refused($e->getMessage(), 422);            // the words the shopper would have read
    }

    return ['items' => $cart->items];
});
```

- **Only where there is a shopper**: a route other than a `GET` that a page of the site called with its nonce, as
  `window.orillacart.api()` does. `isHere()` says so; elsewhere the calls throw a `LogicException`.
  Since version 68 `show()` also works in what you print in the slots of the cart and the checkout, which no page cache
  keeps.
- **The page follows by itself.** The answer says that the cart changed, and the cart page, the checkout's summary or the
  small cart is drawn anew. The document hears `orillacart:cart-changed`, and `orillacart:drawn` once parts of the page
  are new: bind to them again there.
- **Mark what must stay** with `data-orillacart-stays="…"`, a value that changes with what is in it. An element of yours
  with the same mark in the page drawn anew is left as it is, a frame or a map with the shopper's work in it.
- `forTrying()` is an empty cart apart from any shopper's, for tests: run them in a transaction undone afterwards.

## Making customers and quoting orders

From API 27 an add-on makes the shop's customers as the shop makes one by hand, and finds them:

```php
use OrillaCart\Extension\Customer\NewCustomer;
use OrillaCart\Extension\Order\OrderAddress;

$customers = $registry->customers();
$address = new OrderAddress('Ada', 'Lovelace', '1 Navy Way', 'Arlington', '22201', 'US', 'VA', '555');
$ada = $customers->create(new NewCustomer('ada@example.com', 'Ada', 'Lovelace', billing: $address));
$found = $customers->search(email: 'ADA@example.com'); // [$ada]
$named = $customers->search(null, words: 'Lovelace', limit: 10);
```

`create()` sends no sign-up email and tells nobody; the password is one nobody knows until the customer sets theirs
with the lost-password link (the shop's welcome email says how). The addresses given go in the account's address
book as where checkout starts, the billing one for shipping too when only it is given; without them the account
keeps none. `test: true` makes a test customer (design 62). An email with an account already, an address the shop
cannot take or, on a network of sites, any customer at all (the shop invites the real ones, and a network has no
test customers) is an `\InvalidArgumentException` saying why. `search()` answers the customer of a whole email, any case, or those with
the words in their email or name, newest first, at most 100; never staff, never another site's users.

Since version 62 `groups()` lists the shop's customer groups, and `joinGroup($customerId, $groupId)` and
`leaveGroup(…)` put a customer in one and take them out; the groups they are in besides stay as they are. Price rules
give groups their prices, so what you change is what someone pays: say so to the owner. Since version 68
`fillGroup($groupId, $customerIds)` makes the group hold these customers and no others, for a group your add-on keeps
in step with something: who was put in it by hand leaves it. A price made for someone by such a computer has to be told
to them before they order (EU directive 2011/83, article 6); `groupsPricing($customerId, $productId)` says which of the
customer's groups have a price rule of their own for a product now, so that you say it where it is so.

`$registry->orderCreation()->quote($request)` prices a `NewOrderRequest` as `create()` would and places nothing: an
`OrderQuote` with whether it ships, the `ShippingChoice`s the shop offers for its address (`id`, `carrier`, `name`,
`price`, `tax`, `total`, `toPickupPoint`), the chosen or first one, the payment methods for its billing country, and
its subtotal, shipping, tax and total. An order whose items ship nothing takes no shipping option.

## Export columns

Version 4 lets an add-on add columns to the shop's exports. The shop manager sees them beside the shop's own in
the export dialog, chooses which to export and in what order, and the shop keeps that choice.

- `OrillaCart\Extension\Order\OrderColumn` is a column of the orders export: `id()`, `label()` (the dialog's and
  the file's header) and `value(OrderSummary)`, the order's cell. Register it with `$registry->orderColumn(...)`.
- `OrillaCart\Extension\Catalog\ProductColumn` is a column of the products file, with `value(ProductItem)` for
  a product or one of its variations (`ProductItem` has their ids, name, SKU and price). Register it with
  `$registry->productColumn(...)`. Implement `ImportsProductColumn` too and the import reads the column back:
  `import(ProductItem, $value)` runs after the shop saved the row's product; throw `InvalidArgumentException` to
  report the row's value as refused.

Column ids are unique among their kind, the shop's own ids included (`number`, `email`, `total`, `sku`,
`price`…): a column with a taken id is logged and left out. A column that throws gives an empty cell, and is
logged.

```php
if ($registry->version() >= 4) {
    $registry->orderColumn(new class implements OrillaCart\Extension\Order\OrderColumn {
        public function id(): string { return 'warehouse'; }
        public function label(): string { return __('Warehouse', 'my-add-on'); }
        public function value(OrillaCart\Extension\Order\OrderSummary $order): string
        {
            return (string) get_option('my_warehouse_of_' . $order->number, '');
        }
    });
}
```

## Filters and searches of the lists

Version 8 lets an add-on help the shop find orders and products by what the add-on knows about them.

- `OrillaCart\Extension\Order\OrderFilter` is a filter of the Orders screen, under "Details" ("Exported to the
  warehouse"): only `id()` and `label()`. The add-on marks the orders it applies to when that happens, with
  `$registry->orders()->mark($number, 'filter_id')`, and takes the mark off with `unmark()` (`isMarked()` reads
  it). The shop keeps the marks and filters by them in the database, so a filter on a hundred thousand orders
  costs what one on ten does, and the add-on is not asked while the list loads. A mark goes with its order.
- `OrillaCart\Extension\Catalog\ProductFilter` is the same for the products list, which offers the add-ons'
  filters in one list: mark with `$registry->products()->mark($productId, 'filter_id')`.
- `OrillaCart\Extension\Order\FindsOrders` and `OrillaCart\Extension\Catalog\FindsProducts` answer the search
  boxes by the add-on's own text (a warehouse's reference, a barcode): `findOrders(string)` gives order numbers,
  `findProducts(string)` product ids, of which the shop takes 500 and lists them beside what it finds itself.
  Orders are searched from three characters.

Register them with `$registry->orderFilter()`, `orderSearch()`, `productFilter()` and `productSearch()`. Ids are
lowercase letters, digits and underscores, up to 40; an order filter cannot take the id of one of the shop's own
(`coupon`, `return`, `gift_card`, `backorder`, `personalised`, `note`, `downloads`): it is logged and left out.
A search that throws or answers with something other than ids is logged and finds nothing; the list still shows.
Marking with an id that cannot be one throws `InvalidArgumentException`; marking an order or product the shop
does not have returns false.

```php
if ($registry->version() >= 8) {
    $registry->orderFilter(new class implements OrillaCart\Extension\Order\OrderFilter {
        public function id(): string { return 'warehouse_sent'; }
        public function label(): string { return __('Sent to the warehouse', 'my-add-on'); }
    });
    add_action('my_warehouse_accepted', static function (int $number) use ($registry): void {
        $registry->orders()->mark($number, 'warehouse_sent');
    });
}
```

## Tax services

Version 9 lets an add-on work out the shop's taxes with a tax service (Avalara, TaxJar, Stripe Tax, Vertex),
as shops selling across US states need: rates below the state (counties, cities, districts) follow street
addresses, not postcodes. Register an `OrillaCart\Extension\Tax\TaxProvider` with `$registry->taxProvider()`;
the shop manager chooses it in Shop → Tax, and what checkout does when it cannot be reached: tax at the shop's
own rates and note it on the order, or ask the customer to try again (a provider that implements
`FailsClosed` always refuses).

- `quote(TaxRequest)`: checkout, manual and edited orders ask for the tax of every line, the items, the shipping
  and each fee (`TaxRequestLine`: an id such as `item:0`, `shipping` or `fee:1`, its kind, the shop's tax group
  id as `taxCode`, the quantity and what it costs before tax after its discounts). `serviceCode` is what your
  service calls the goods (`PC040100`, `txcd_99999999`): the shop manager sets it on each tax group in Shop → Tax,
  and on a product whose goods differ from its group's; null when they set none. The request has the ship-from
  and ship-to addresses (street and city once the customer typed them), the customer, their exemption
  certificate when the shop has one on file, and the order being edited. Answer a `TaxResult` of `TaxLine`s by
  line id: each rate's name, percent, jurisdiction (country, region, level, the code returns are filed under,
  its name), what it was charged on, the amount, and `exempt` for a rate the exemption covers (amount 0). The
  shop keeps an answer ten minutes for the same request (lines, addresses, customer, day), so the cart,
  checkout and placing the order ask once; answers it cannot use (unknown lines, numbers that are not,
  tax below zero) count as a failure.
- `commit(TaxedOrder)`: the order was paid; record the sale with the taxes it charged and return your reference,
  which the order keeps. `refund(TaxedOrder, TaxRefund)` reports the tax inside money given back, and
  `void(TaxedOrder)` a recorded order cancelled. They run as background jobs (lane `tax`) and are tried again
  when they throw.

Only orders your service taxed are committed to it; orders taxed at the shop's own rates, and prices that
include tax, never reach it.

## E-invoices

When the shop makes e-invoices (Settings → Invoices: UBL as Peppol BIS Billing 3.0, or CII as XRechnung), each
invoice and credit note is also an EN 16931 XML file: downloaded from its page (`&format=xml`), and on the
customer's emails next to the PDF. Version 10 lets an add-on send them on, through a Peppol access point or a
country's own platform: register an `OrillaCart\Extension\Invoice\EInvoiceSender` with
`$registry->eInvoiceSender()`.

- `send(EInvoiceFile)`: a document was issued (an order paid, money given back). The file has its number, kind
  (`invoice` or `credit_note`), the order, the format, the file name and the XML, and the buyer's email, country,
  tax number and own reference to find the recipient. `buyerPeppolId` (such as `9930:DE123456789`) is set when
  the file is for Peppol: UBL, and both the shop (its Peppol ID in Settings → Invoices, or its VAT number's) and
  the buyer (their VAT number's) have one; a consumer's invoice is plain EN 16931 and has none. It runs as a background job (lane `invoices`), one for each
  sender, and is tried again when it throws.

## Mailing lists

Version 6 lets an add-on send the newsletter's sign-ups to a newsletter service (Mailchimp, Brevo…). The shop
keeps every sign-up itself, with the words the customer agreed to, when and where (checkout or their account);
the shop manager turns each add-on's list on or off (Shop → Customers → Newsletter), and can download the
subscribers.

```php
if ($registry->version() >= 6) {
    $registry->mailingList(new class implements OrillaCart\Extension\Marketing\MailingList {
        public function id(): string { return 'acme_mail'; }
        public function name(): string { return __('Acme Mail: Customers', 'my-add-on'); }
        public function subscribe(OrillaCart\Extension\Marketing\Subscriber $subscriber): void
        {
            $response = wp_remote_post('https://api.acme-mail.example/members', ['body' => [
                'email' => $subscriber->email,
                'name' => trim("{$subscriber->firstName} {$subscriber->lastName}"),
                'consent' => $subscriber->consent,
                'consented_at' => $subscriber->subscribedAt->format(DATE_ATOM),
            ]]);
            if (is_wp_error($response) || wp_remote_retrieve_response_code($response) >= 500) {
                throw new OrillaCart\Extension\ProviderUnavailable('Acme Mail', 'not reachable');
            }
        }
        public function unsubscribe(string $email): void { /* … */ }
    });
}
```

- The shop tells a list in the background (a job in the mail lane), never while the customer waits: of each
  sign-up, of each unsubscribe in the account, and of the people the privacy tools erase. Turned on, a list gets
  everyone subscribed so far.
- Throw `ProviderUnavailable` when the service cannot be reached: the shop asks again later, up to six times.
  Anything else is logged, and the job is left among the failed ones (Shop → Background jobs) to retry.
- `subscribe()` may come again for someone already on the list (a retry, a list turned on again): treat it as
  updating them.
- When the service says someone unsubscribed there (its own link, a complaint), tell the shop:
  `do_action('orillacart_newsletter_unsubscribed', $email, $listId)` (version 12). They leave the shop's
  newsletter, and the other lists hear it, so turning on another list never signs them up again.
- A list whose service can delete a contact implements `ForgetsSubscribers` (version 12): `forget($email)` is
  called for a person the privacy tools erase, on every list the shop knows, the ones turned off included; the
  others get `unsubscribe()`.
- A customer who changes their email in WordPress takes their sign-up along: the list hears the old address leave
  and the new one join. Every shop email to someone subscribed carries a signed link to unsubscribe, which asks
  them to confirm.

### Coupons of your own

`$registry->coupons()->create(new NewCoupon('My add-on', Discount::Percent, '10', prefix: 'THANKS'))` makes a code for
one order (version 63) and gives its id and code, `THANKS-7KQ2M9XDFR`: the shop makes what follows the prefix, so nobody
guesses another customer's. `NewCoupon` says when it ends, how many orders may use it, what it holds for, and
(version 65) which customer groups it is kept for, whose customers log in to use it. Made
inside your transaction it is kept or undone with your own rows. `withdraw($madeBy, $id)` deletes one you made; orders
that used it keep their discount. The owner's list of coupons leaves out what add-ons made, as there may be one for each
customer: a search finds them. Name nobody in the description, which an erasure does not reach.

### Writing to subscribers yourself

An add-on that writes to customers asks who agreed to it (version 60). `$registry->newsletter()` gives:

- `isSubscribed($email)`: signed up, confirmed where the shop asks for that, and not left. Ask right before each email,
  not once when the email was planned.
- `subscribers($after, $limit)`: those subscribed, a page at a time by id: `$after` is the last id of the page before.
- `find($id)`: one sign-up, also of someone who left (`subscribed` is false).

`ShopEvent::NewsletterChanged` tells the id of each sign-up that was confirmed or left, and whether it is subscribed now.
Someone who changes their address keeps the id, and is off the newsletter until they confirm the new one. An erased
sign-up is told to those who hold personal data (Privacy), not by this event. The shop puts its link to unsubscribe in
every email to a subscriber, those of `$registry->emails()` too.

## Tools for the AI assistant

Version 15 lets an add-on give the shop's AI assistant (MCP, see docs/assistant.md) its own tools, beside the
shop's: a courier add-on's "book a pickup", a marketplace's "read its orders". The owner sees them in
Shop → Integrations under the add-on's name and ticks them per API key, like the shop's areas.

A tool's `capability()` is the staff right whoever calls it needs: `manage_orillacart` (the full shop manager), another
of the shop's staff rights such as `orillacart_view_orders`, or a right the add-on brought itself. A tool that names
anything else (a customer's capability, one of WordPress's such as `manage_options`, none) is left out and logged, as a
route that is not staff's gets no `#[Tool]`.

```php
if ($registry->version() >= 15) {
    $registry->assistantTool(new class implements OrillaCart\Extension\Assistant\AssistantTool {
        public function name(): string { return 'parcelco_book_pickup'; }
        public function addOn(): string { return 'Parcel Co'; }
        public function title(): string { return 'Book a pickup'; }
        public function description(): string
        {
            return 'Asks Parcel Co to collect an order\'s parcels on a day; answers with the pickup\'s number.';
        }
        public function inputSchema(): array
        {
            return [
                'type' => 'object',
                'properties' => [
                    'order_id' => ['type' => 'integer', 'minimum' => 1],
                    'day' => ['type' => 'string', 'format' => 'date', 'description' => 'Y-m-d, a working day.'],
                ],
                'required' => ['order_id', 'day'],
                'additionalProperties' => false,
            ];
        }
        public function capability(): string { return 'manage_orillacart'; }
        public function readOnly(): bool { return false; }
        public function risk(): ?string { return null; }
        public function run(array $arguments, OrillaCart\Extension\Assistant\ToolCall $call): ?array
        {
            $booking = my_parcelco_book((int) $arguments['order_id'], (string) $arguments['day']); // the add-on's own code
            if ($booking === null) {
                throw new OrillaCart\Extension\Assistant\ToolRefused('That order has no parcels to collect.');
            }

            return ['pickup' => $booking, 'day' => $arguments['day']];
        }
    });
}
```

- **The name** starts with the add-on's own prefix: `addOn()` in lowercase letters and digits, its words run
  together or joined by underscores, then an underscore ("Parcel Co": `parcelco_` or `parcel_co_`). One without
  it, one any of the shop's tools has (its routes', WordPress's, the setup's, `find_tools`…), or one that is not
  lowercase letters, digits and underscores, is left out and logged, as is a schema that is not an object's.
- **The description** is what the model reads first: say what the tool does and what it changes. A new key's list
  holds the shop's everyday tools only: the assistant finds yours with `find_tools`, by the words of its name, title
  and description, or by your add-on's name.
- **The shop checks before `run()`**: the user's capability and the key's role (`capability()` may name one of
  the shop's rights, such as `orillacart_orders`, so that an order desk's assistant has the tool; with
  `manage_orillacart` it is a full manager's alone), the key's scope (a read-only key is offered only
  tools whose `readOnly()` is true), and the owner's choices for the key. A tool with a `risk()` the owner wants
  to be asked about waits for their yes: `MONEY`, `DELETING`, `CUSTOMERS`, `OPENING`, `PUBLISHING` or `CHANGES`.
  A tool that does not only read and whose `risk()` is null is `CHANGES`: an add-on's change always waits for
  the owner's yes where they ask about changes. Only tools that only read are WordPress abilities.
- **Check the arguments yourself**, as the schema says: the shop passes them as the model sent them. Throw
  `ToolRefused` with what to correct, and details (each field) if it helps; the model reads both. Anything else
  thrown is logged, and the model is told the tool failed.
- **A tool that changes something** is written into the change log as the assistant's, with the key's name,
  whatever way the call ended: one that refused or failed may have changed a part before it did, and its line says so.
- **`ToolCall`** says whom the assistant acts as (`userId`) and with which key (`keyName`).

A route the add-on has already can be a tool too ([Routes](#routes)). A text the assistant should read first, such as a
guide to the tools, is a resource of the MCP server (version 42); every assistant of the shop's may read it:

```php
$registry->assistantText(new OrillaCart\Extension\Assistant\AssistantText(
    'bookings://guide', 'bookings_guide', 'How bookings work', 'Read before using the bookings_ tools.',
    fn(): string => file_get_contents(__DIR__ . '/guide.md'),
));
```

## Product blocks

Version 16 lets an add-on give product pages, product cards and landing pages a block of its own, beside the
shop's product blocks (design 50): a size guide, a delivery estimate, a badge.

```php
if ($registry->version() >= 16) {
    $registry->productBlock(new class implements OrillaCart\Extension\Storefront\ProductBlock {
        public function id(): string { return 'sizes_guide'; }
        public function title(): string { return __('Size guide', 'my-addon'); }
        public function description(): string { return __('The sizes of the product, with how to measure.', 'my-addon'); }

        public function render(OrillaCart\Extension\Storefront\ShownProduct $product, array $settings): string
        {
            return '<p>' . esc_html(sprintf(__('Sizes of %s', 'my-addon'), $product->name)) . '</p>';
        }
    });
}
```

- **The shop registers it** as `orillacart-addon/{id}` (underscores become dashes: `orillacart-addon/sizes-guide`),
  with a Product setting, and shows it in the editor's inserter with a preview the server renders.
- **The product** is the one the block renders for: the page's (in the product template), the card's (in the
  Products block's Product card), a Single product block's, or the one its Product setting names. Without one, or
  for a product not for show, the block shows nothing and `render()` is not called.
- **`ShownProduct`** is the product as the shopper is shown it: id, name, address, SKU, price and the regular
  price while on sale, whether it is for sale, how many are in stock, its stars and number of reviews.
- **Escape what you return.** An empty string shows nothing; anything thrown is logged and shows nothing.

## Site blocks

Version 24 lets an add-on give the whole site a block, beside its product blocks: a banner, a newsletter form, a
store locator, placed anywhere the editor or the Site Editor takes blocks, with settings the owner fills in the
block's sidebar (Shopify's app blocks).

```php
if ($registry->version() >= 24) {
    $registry->siteBlock(new class implements OrillaCart\Extension\Storefront\SiteBlock {
        public function id(): string { return 'acme_banner'; }
        public function title(): string { return __('Banner', 'my-addon'); }
        public function description(): string { return __('A line of news for every page.', 'my-addon'); }
        public function settings(): array
        {
            return [
                new OrillaCart\Extension\Setting('text', __('Text', 'my-addon')),
                new OrillaCart\Extension\Setting('tone', __('Tone', 'my-addon'), OrillaCart\Extension\Setting::CHOICE, choices: ['info' => 'Info', 'sale' => 'Sale']),
            ];
        }

        public function render(array $settings): string
        {
            return '<p class="acme-banner ' . esc_attr($settings['tone'] ?? 'info') . '">' . esc_html($settings['text'] ?? '') . '</p>';
        }
    });
}
```

- **The shop registers it** as `orillacart-addon/{id}`, the name product blocks have too, so an id is one add-on
  block's, product or site.
- **Settings** are text, number, boolean and choice settings (a secret is not a block's). The block's sidebar shows
  them; `render()` gets what the owner set, checked against them: text up to 2000 characters, a number, on or off,
  one of the choices. One never set, or set to what it does not take, is missing.
- **Escape what you return.** An empty string shows nothing; anything thrown is logged and shows nothing.

### A block that takes its place by itself (version 44)

A site block or a product block that also implements `StandsBeside` is put beside the shop's own blocks without the
owner placing it:

```php
if ($registry->version() >= 44) {
    $registry->siteBlock(new class implements OrillaCart\Extension\Storefront\SiteBlock, OrillaCart\Extension\Storefront\StandsBeside {
        public function id(): string { return 'acme_gift'; }
        // … as above
        public function beside(): array { return ['cart-items' => self::AFTER, 'checkout-items' => self::AFTER]; }
    });
}
```

- **The names are the shop's blocks** (the folders of `blocks/`), without `orillacart/`. A name the shop does not
  have is logged and passed over.
- **It is the owner's from then on.** The editor shows it as any block: moved, set or removed, and a removed one does
  not come back (WordPress's block hooks).
- **Beside, never inside** one of the shop's blocks: a block put into an empty one would replace its default layout.
  To print inside a part, use its [slot](#page-slots).
- On WordPress before 6.8 it stands only in the default layouts and in templates, not on a page the owner arranged.

### Blocks for layouts (version 28)

A site block that implements `PlacedSiteBlock` holds the blocks the owner places in it (tabs, an accordion, a
section), is told where it is, and may have an editing screen of its own:

```php
if ($registry->version() >= 28) {
    $registry->siteBlock(new class implements OrillaCart\Extension\Storefront\PlacedSiteBlock {
        public function id(): string { return 'acme_tabs'; }
        public function title(): string { return __('Tabs', 'my-addon'); }
        public function description(): string { return ''; }
        public function settings(): array
        {
            return [
                new OrillaCart\Extension\Setting('accent', __('Accent', 'my-addon'), OrillaCart\Extension\Setting::COLOR),
                new OrillaCart\Extension\Setting('tabs', __('Tabs', 'my-addon'), OrillaCart\Extension\Setting::LIST, fields: [
                    new OrillaCart\Extension\Setting('title', __('Title', 'my-addon')),
                    new OrillaCart\Extension\Setting('icon', __('Icon', 'my-addon'), OrillaCart\Extension\Setting::IMAGE),
                ]),
            ];
        }
        public function inner(): bool { return true; }
        public function render(array $settings): string { return $this->renderIn($settings, new OrillaCart\Extension\Storefront\BlockPlace()); }
        public function renderIn(array $settings, OrillaCart\Extension\Storefront\BlockPlace $place): string
        {
            return '<div class="acme-tabs" style="--accent:' . esc_attr($settings['accent'] ?? '#000') . '">' . $place->content . '</div>';
        }
        public function editor(): ?OrillaCart\Extension\Storefront\BlockEditor { return null; }
    });
}
```

- **A block's own kinds of settings**: `IMAGE` (the media library's; `render()` gets `{ id, url, alt, width,
  height }`), `LINK` (http(s), `mailto:`, `tel:`, a path or `#…`), `COLOR` (`#rrggbb`), `PRODUCT` (a published
  product's id), `CATEGORY` (a product category's id), `RICH_TEXT` (HTML as a post holds it) and `LIST` (items, each
  a map of its `fields`, none a list or a secret; up to 50). Each is checked as `render()` gets it; one that does not
  hold is missing. They are a block's only: other settings screens leave them out.
- **`BlockPlace`**: `postId` (the post or page it is on), `preview` (the editor is showing it) and `content`, the
  blocks inside it, rendered: print it as it is.
- **`editor()`**: a `BlockEditor` whose `document` is an editing screen of its own, shown in a sandboxed frame of the
  block's sidebar (no cookies, no nonce, no network). Its script runs in a worker (design 83), reads the block's
  settings with `orillacart.block.get()`, sets them with `block.set({ … })` (only the declared ones are kept), and
  calls the routes of the scripted extension `extension` names; what else it may do is in the
  [guide to extension scripts](../companions/orillacart-extensions/docs/extension-scripts-guide.md), §9. Its notices begin with "Extension", `name` (API 33,
  else `extension`) and `extension`. The document loads `build/admin/extension-runtime.js` of the extensions plugin
  after an element that gives it what to run:
  `<script type="application/json" id="orillacart-frame">{"screen": "<HTML>", "worker": "<address of extension-worker.js>", "scripts": [{"name": "editor.js", "code": "…"}], "broken": "<said when it does not start>"}</script>`,
  with every `<` inside written `\u003c`. The shop puts the frame's key first in the document's head, after the
  doctype, `<html>` and `<head>` it opens with, and the runtime takes it from there. `null` keeps the sidebar's
  controls alone.

`$registry->blockPattern()` gives the editor a layout to insert, a `BlockPattern`: `id`, `title`, `description`,
`categories` (WordPress's, or `shop`, the default) and `content`, block markup. It is registered as
`orillacart-addon/{id}`. Inserting it writes it into the post, so it is cleaned as an extension's template prints
(no script, no handlers), and one whose blocks' attributes hold HTML is left out and logged.

## Templates others write

Version 24 lets an add-on bring storefront templates it does not trust with PHP, render the storefront's
templates itself, and give templates a filter:

```php
if ($registry->version() >= 24) {
    // A theme the shop's owner uploaded: its orillacart/ folder overrides the shop's templates, in the sandbox.
    $registry->untrustedTemplates(new class implements OrillaCart\Extension\Storefront\UntrustedTemplateFolders {
        public function folders(): array { return [get_stylesheet_directory() . '/orillacart']; }
    });
    $registry->templateFilter(new class implements OrillaCart\Extension\Storefront\TemplateFilter {
        public function name(): string { return 't'; }
        public function apply(mixed $value, array $arguments): mixed { return my_words()[$value] ?? $value; }
        public function isHtml(): bool { return false; }
    });
    $html = $registry->templates()->render('sections/hero.twig', ['heading' => 'Fresh from the kiln']);
}
```

- **Untrusted folders** are looked in before the theme's and the shop's own, by the same names
  (`storefront/_product_card.html.twig`). Their templates render sandboxed (the
  storefront's tags, filters and functions, no methods or properties, no PHP functions such as `constant`) and on
  its budget of loop turns. They are compiled and cached apart from trusted templates of the same file.
- **`templates()->render(name, context)`** renders a template as the shop does, from the untrusted folders', the theme's
  or the shop's own; `exists(name)` says whether one is found. A missing template, or one
  the sandbox refuses, throws `TemplateFailed`.
- **`templates()->names()`** (version 25) lists the shop's own storefront and email templates, those an override may
  replace; **`original(name)`** gives the shop's own source of one as it ships, whatever overrides it: what an
  override starts from.
- **A template filter** reaches every storefront template, the sandboxed ones too. Its answer is escaped unless
  `isHtml()`. One named as a filter the shop has is left out, and logged.

### Words in HTML you print yourself (version 49)

WordPress looks for shortcodes in a page after its blocks have printed, in attributes as well. A search field that shows
`[gallery ids=1]` as a visitor typed it runs that shortcode, though it went through `esc_attr()`. The storefront's Twig
templates write a `[` as `&#91;` by themselves. A block that prints HTML of its own uses `Markup\PageText`:

```php
use OrillaCart\Extension\Markup\PageText;

echo '<p>' . PageText::escaped($words) . '</p>';
echo '<script type="application/json" data-mine>' . PageText::json($data) . '</script>';
```

`PageText::closed()` does the same to text WordPress has escaped (`PageText::closed(esc_html($title))`). In a template,
data for a script is `{{ data|page_json }}`.

## Products in several languages

With Polylang or WPML, a product's translation is a WordPress post of its own that holds the product's text in
another language; the product, with its price, stock, variations and orders, is the original (design 51). Version
17 tells an add-on which post is which:

```php
if ($registry->version() >= 17) {
    $languages = $registry->productLanguages();
    $product = $languages->product(get_the_ID());      // a translation's post gives its original
    $page = get_permalink($languages->shown($product)); // the translation in the shopper's language, if published
}
```

- **Ids the shop gives an add-on are the product's**: in `ShownProduct`, order lines, price queries and the
  extension API's other value objects. `orillacart_product_viewed` passes the page's post, which may be a
  translation: take it to `product()` first.
- **`languages()`** lists the site's content language codes, and is empty when no plugin translates the site.

### Words of your own that the owner translates

Texts in your code are translated with `__()` and your `.po` files. What the owner writes, such as the names of a
bookings plugin's services, is kept by you in the site's default language, and by the shop in the others (version 42).
Say what has words, and read each in the language shown:

```php
use OrillaCart\Extension\Translation\{HoldsWords, Word, WordList};

final class ServiceWords implements HoldsWords
{
    public function __construct(private Services $services) {}

    public function name(): string { return 'bookings_service'; }

    public function label(): string { return 'Booking service'; }

    public function words(int $id): ?WordList
    {
        $service = $this->services->find($id);

        return $service === null ? null : new WordList(
            $service->name,
            new Word('name', $service->name, 'Name'),
            new Word('about', $service->about, 'Description', multiline: true),
        );
    }

    public function ids(int $after, int $limit): array { return $this->services->idsAfter($after, $limit); }
}

$words = $registry->words(new ServiceWords($services));

// Where the service is shown:
echo esc_html($words->text($service->id, 'name') ?? $service->name);
```

- **The owner translates them** under Settings → Advanced → "Words of plugins". With a screen of your own, register with
  `ownScreen: true` and use `languages()`, `translations($id)` and `save($id, …)`; `save()` throws `Rest\Refused`, so a
  route of yours answers what was wrong by itself.
- **With WPML's translation services** each thing is a package its translators get, and what they finish comes back by
  itself. Call `changed($id)` when the thing is saved, so they get its words as they are now. With Polylang the owner
  types the translations.
- **`text()` answers null** in the default language and for a word not translated: show your own then. A translation is
  plain text, up to 5,000 characters: escape it.
- **A word with a plural** says so (`new Word('seats', '%d seat', 'Seats', plural: '%d seats')`), and
  `plural($id, 'seats', $count)` gives the form the language uses for that many.
- Call `forget($id)` when the thing is deleted. A word's key and the holder's name never change: the translations are kept
  under them.
- Never put a person's details in a word: translators outside the shop read them.

## The Home screen

Shop → Home shows what the shop did today and this week, what needs the shop manager ("Needs you": orders that
wait, low stock, failed jobs, status warnings), and the latest orders. An add-on puts its own figures and lines
there with a `OrillaCart\Extension\Home\HomeContributor`:

```php
$registry->homeContributor(new class implements OrillaCart\Extension\Home\HomeContributor {
    public function id(): string { return 'acme_returns'; }
    public function tiles(): array
    {
        return [new OrillaCart\Extension\Home\HomeTile('Returns', '3', 'open', admin_url('admin.php?page=acme-returns'))];
    }
    public function needsYou(): array
    {
        return [new OrillaCart\Extension\Home\HomeLine('3 returns to accept', admin_url('admin.php?page=acme-returns'), OrillaCart\Extension\Home\HomeLine::WARNING)];
    }
});
```

- `tiles()` gives figures, each a label, the value as text, a line under it and where it leads; they come after
  the shop's own.
- `needsYou()` gives lines for what waits now, each with where to act and how pressing it is (`ATTENTION`,
  `WARNING`, `INFO`); give none when nothing waits, so the list can say "Nothing needs you."
- A URL is a Shop page with its query (`orders?status=processing`), an admin page (`admin.php?page=…`), a path
  of the site, or an http(s) URL on the site's own hosts; any other is dropped (the line or tile shows without a
  link) and logged.
- Both are asked each time the screen opens: keep them quick. A contributor that throws is logged and left off
  the screen; the screen still shows.

## Page slots

The templates print what add-ons echo in these actions:

| action | where | arguments |
|---|---|---|
| `orillacart_product_before_form`, `orillacart_product_after_form`, `orillacart_product_after_details` | the product's buying panel | product id |
| `orillacart_cart_before`, `orillacart_cart_after_totals`, `orillacart_cart_after` | the cart | |
| `orillacart_checkout_before_details`, `orillacart_checkout_after_billing`, `orillacart_checkout_after_shipping`, `orillacart_checkout_after_details` | the checkout form | |
| `orillacart_checkout_before_place_order` | above the "Place order" button (printed anew when the totals change) | |
| `orillacart_receipt_after` | the receipt, after checkout and in the account | order number |
| `orillacart_account_after` | under the account page | the section shown (`orders`, `order`, `downloads`, `addresses`, `emails`, `wishlist`, `assistants` or `tax-exemptions`; null for a visitor), the customer (`id`, `email`, `first_name`, `last_name`; null for a visitor) |
| `orillacart_email_after_order` | each order email, after the addresses | order number, whether it is the shop's email |

The cart is made of blocks the owner arranges. `cart_before` and `cart_after` are around them, and
`cart_after_totals` is under the *Cart totals* block, wherever it is; a cart without that block prints it nowhere.
A theme or an extension overrides the template of one part, `storefront/_cart_items.html.twig`, `_cart_totals`, `_cart_notices`, `_cart_coupons`, `_cart_actions` or
`_cart_cross_sells`.

The page of an order is made of blocks too, after checkout and in the account: `receipt_after` is under them. Its
parts' templates are `storefront/_order_thanks.html.twig`, `_order_facts`, `_order_notices`, `_order_pay_now`,
`_order_downloads`, `_order_items`, `_order_totals`, `_order_messages`, `_order_addresses`, `_order_delivery`,
`_order_returns`, `_order_answers` and `_order_again`.

So is the checkout. Each of its slots is printed by the block it is about, wherever the owner moved it:
`checkout_before_details` over the contact, `checkout_after_billing` under the billing address,
`checkout_after_shipping` under the shipping address (for an order that is shipped), `checkout_after_details` under
the account, and `checkout_before_place_order` over the order button. These blocks cannot be left out, so what you
print there always shows. The parts' templates are `storefront/_checkout_contact.html.twig`,
`_checkout_billing_address`, `_checkout_business`, `_checkout_shipping_address`, `_checkout_note`,
`_checkout_questions`, `_checkout_account`, `_checkout_items`, `_checkout_totals`, `_checkout_coupons`,
`_checkout_gift_cards`, `_checkout_shipping`, `_checkout_payment`, `_checkout_terms` and `_checkout_place_order`.

The account's parts are `storefront/_account_login.html.twig`, `_account_register`, `_account_find_order`,
`_account_menu`, `_account_order_list`, `_account_order_heading`, `_account_files`, `_account_address_book`,
`_account_email_choices`, `_account_assistant_list` and `_account_tax_certificates`; `account_after` is under them all.

A product's page is made of blocks too. The Add to cart block prints `product_before_form` over its form, and
`product_after_form`, then `product_after_details`, under it. The parts' templates are
`storefront/_add_to_cart.html.twig` (the form around the blocks), `_product_choices`, `_product_personalisation`,
`_product_quantity`, `_add_to_cart_button`, `_product_wishlist`, `_product_back_in_stock`, `_product_contents`,
`_product_gallery`, `_product_price`, `_product_sku`, `_product_stock`, `_product_downloads` and `_product_excerpt`.
A classic theme's product page is drawn from the same blocks.

The product list's are `storefront/_products_search.html.twig`, `_products_categories`, `products-sort`,
`product-filters`, `active-filters`, `products-count`, `_products_layouts`, `_products_list` and
`products-pagination`. A product's card and row are blocks, so an add-on's product block goes in them; the rows of
products beside another (related products, the cart's products to add) use `_product_card.html.twig`.

Escape what you print. A theme that overrides a template keeps the slots it copies. `slot()` in a template
reaches these and no other action: `{{ slot('order_paid', 7) }}` is an error, not an order paid.

## Emails and templates

- `orillacart_email_attachments` filters the files attached to an email (paths that exist), with the email's
  kind and its order number. The kinds about an order are `order_received`, `payment_reminder`,
  `order_processing`, `order_backordered`, `tracking_added`, `order_shipped`, `ready_for_pickup`,
  `order_completed`, `order_cancelled`, `order_failed`, `order_refunded`, `customer_note`, `receipt_link`,
  `withdrawal_link` and `withdrawal_received` to the customer, and `new_order`, `order_attention`,
  `payment_failed` and `refund_made` to the shop. The others have no order: `account_confirm`,
  `account_exists`, `account_welcome`, `cart_reminder`, `gift_card`, `exemption_reviewed`,
  `exemption_expiring`, `email_confirmation`, `newsletter_confirm`, `withdrawal_not_found` and
  `back_in_stock` to a customer or visitor, `low_stock`, `exemption_received` and `withdrawal_unmatched` to the
  shop, and `extension` for one an extension sends. Order emails go out from a background job, so the filter
  runs there.
- `orillacart_email_headers` filters the header lines, with the same arguments.
- `orillacart_template_paths` adds folders of templates: the shop looks in the theme's `orillacart/` folder, then
  in these, then in its own `templates/`. A file with the same path (`storefront/_order_items.html.twig`) replaces the
  shop's.
- The shop writes its emails on the Emails screen, as a subject and a list of pieces
  ([design 90](designs/90-emails-in-blocks.md)). Templates draw what the pieces hold: the frame
  (`emails/layout.html.twig`), the values (`emails/values.html.twig`) and one file for each part
  (`emails/parts/order-items.html.twig` and its neighbours); a theme or an add-on may replace each. Emails render apart
  from the storefront, always in Twig's sandbox: a template may use Twig's tags, filters and tests (not `constant`,
  `source` or calling methods), the shop's `__`, `_n`, `money`, `shop_date`, `address_lines` and `slot`, and the values
  the email is given.
- A field an extension declares on orders, customers or products with `themes: true` is a value the shop can put in the
  emails about them, as `{order.courier.note}` in a text; the shop finds it in the editor under the extension's name. One
  on products can also be shown under each item of an order: the shop picks those on the Emails screen. Lists, maps and
  fields without `themes` are not offered.

### Parts of the emails

An add-on can have something to say in the shop's emails: the points an order earned, how to care for what was bought.
It brings a part, and the owner puts it in an email under **Add**, where they want it
([design 91](designs/91-extensions-parts-in-emails.md), version 46):

```php
$registry->emailPart(new class implements OrillaCart\Extension\Notifications\EmailPart {
    public function id(): string { return 'acme_points'; }
    public function title(): string { return __('Points earned', 'acme'); }
    public function description(): string { return __('The points of the order.', 'acme'); }
    public function addOn(): string { return 'Acme Loyalty'; }
    public function about(): array { return [OrillaCart\Extension\Data\ShopRecord::Order]; }
    public function pieces(OrillaCart\Extension\Notifications\ShownEmail $email): array
    {
        return $email->order === null ? [] : [
            ['type' => 'text', 'text' => sprintf(__('This order earned <strong>%d points</strong>.', 'acme'), points_of($email->order))],
            ['type' => 'button', 'text' => __('Spend them', 'acme'), 'url' => home_url('/points')],
        ];
    }
    public function sites(): array { return []; }
});
```

- **Pieces, not HTML.** The shop writes them as it writes its own, in the owner's colours and font, for every mail
  program. `EmailPart::pieces()` lists the kinds. In a text escape what a person typed.
- **`about()`** says which emails offer it (`Order`, `Customer`, `Product`), and it is told the number or id of those only.
- **Links and pictures** go to the shop's own site, or to a host `sites()` names.
- **It only reads**, and quickly: it runs for each email sent and each preview, in the language of the email. No request
  to another server: an email may be written inside a transaction.
- **An email never fails for it.** A part that throws or breaks a rule is left out whole, and the log says why. So is one
  over 30 pieces or 32 KB. An email that names the part of an add-on no longer there goes out without it.

### Emails of the add-on's own

An email the add-on sends itself, such as birthday wishes, can be one the owner lays out beside the shop's, on the Emails
screen under **Emails of extensions** (version 64). The add-on says what it starts as and what its texts may name:

```php
$registry->ownEmail(new class implements OrillaCart\Extension\Notifications\OwnEmail {
    public function id(): string { return 'acme_birthday'; }
    public function title(): string { return __('Birthday wishes', 'acme'); }
    public function addOn(): string { return 'Acme Loyalty'; }
    public function values(): array { return ['first_name' => __('First name', 'acme'), 'code' => __('Coupon code', 'acme')]; }
    public function places(): array { return ['gift' => __('The gift page', 'acme')]; }
    public function samples(): array { return ['first_name' => 'Ada', 'code' => 'HB-7QK2']; }
    public function subject(): string { return __('Happy birthday, {first_name}', 'acme'); }
    public function pieces(): array
    {
        return [
            ['type' => 'text', 'text' => __('Here is something for you: <strong>{code}</strong>', 'acme')],
            ['type' => 'button', 'text' => __('Choose your gift', 'acme'), 'to' => 'gift'],
        ];
    }
    public function sites(): array { return []; }
});

$registry->emails()->sendOwn('acme_birthday', $to, ['first_name' => 'Ada', 'code' => $code, 'gift' => home_url('/gift')], language: 'de_DE');
```

- **Values are plain text**: the shop escapes them, and one that looks like `{code}` stays as it is. One left out says
  nothing, and a text that names only it is left out. A name the email does not have throws an `InvalidArgumentException`.
- **Places** are the addresses its buttons lead to, sent with the email; they are on the shop's site or a host `sites()` names.
- It is asked for its words in the language the email goes in, so `__()` is enough. What the owner writes is
  translated beside it, as the shop's own emails are.
- When it goes is the add-on's to decide, as is whether the reader agreed to it (`newsletter()->isSubscribed()`).
- `emails()->checkOwn()` refuses what `sendOwn()` would and sends nothing, for a trial run.
- **Emails the owner makes in your add-on** (version 69), a row of your table each: `$registry->ownEmailsFrom(fn(): iterable => …)`
  is asked only when the shop needs them, and anew each time. `emails()->laidOut($id)` is the subject the owner gave one
  when they laid it out, null while it goes as it starts; `layoutUrl($id)` leads to its editor, for who may change
  settings. Delete one, and call `emails()->forgetOwn($id)`: its layout and translations go with it.

The action `orillacart_email_after_order` stays for plugins, for HTML of their own; the owner moves or removes what they
all print there as one part, "From extensions". Script extensions have parts alone.

## Addresses

Receipts, the account and emails print addresses in their country's layout: name, street, postcode and city,
region, country by default, and their own for the United States, Canada, Australia, New Zealand, the United
Kingdom, Ireland, Italy, India, Japan, China and Hong Kong. The filter `orillacart_address_format` (layout,
country code) changes a country's layout. A layout is lines of `{name}`, `{first_name}`, `{last_name}`,
`{street}`, `{city}`, `{postcode}`, `{state}`, `{state_code}` and `{country}`; empty parts drop out with their
separators, and empty lines go:

```php
add_filter('orillacart_address_format', static fn(string $format, string $country): string =>
    $country === 'BG' ? "{name}\n{street}\n{city} {postcode}\n{country}" : $format, 10, 2);
```

The shop refuses an order whose postcode does not look like its country's (about sixty countries; any other
country takes any postcode), and keeps postcodes in capitals with single spaces.

### Address checks

Version 5 lets an add-on check the addresses customers enter against a register (Loqate, Google, the post
office's). `OrillaCart\Extension\Checkout\AddressCheck::check(CheckedAddress $address)` gets the billing or
shipping address (`kind`, street, city, postcode, country, state) and returns null when it is fine or the check
cannot tell, `AddressSuggestion::corrected($street, $city, $postcode, $state, $message)` (the parts left null
stay as entered) or `AddressSuggestion::notFound($message)`. Register it with `$registry->addressCheck(...)`.

- When the customer places the order, checkout asks first (`POST /checkout/addresses`, thirty an hour per
  visitor) and shows what the check said: the customer takes the corrected address or keeps theirs. The first
  check with something to say is heard.
- A check never keeps the customer from ordering. An order placed with an address a check would have corrected,
  or could not find, says so in a note for the shop.
- A check that throws is logged and left out. Keep it quick: it runs while the customer waits. One that implements
  `OrillaCart\Extension\FailsClosed` says "The address cannot be checked right now. Try again in a moment." when
  it throws, and checkout refuses the order until it answers.

## Actions and filters

Besides the registry, the shop announces what happens as WordPress actions, after the change is saved, and
lets plugins adjust a few things through filters. Arguments are ids and plain values. A handler of one of the shop's
events that throws is logged with where it is; the change stays, and the other plugins still hear of it.

| action | arguments |
|---|---|
| `orillacart_order_placed` | order number |
| `orillacart_order_status_changed` | order number, new status, previous status |
| `orillacart_order_changed` | order number (its items, its customer's details or whose order it is) |
| `orillacart_order_refunded` | order number, amount, whether it is now refunded in full |
| `orillacart_order_note_added` | order number, the note, whether it is for the customer |
| `orillacart_order_needs_attention` | order number, the reason |
| `orillacart_order_deleted` | order number |
| `orillacart_agent_checkout_completed` | order number, the AI agent's platform: a buyer placed the order it prepared |
| `orillacart_order_ready_for_pickup` | order number: the customer can come and collect it; again each time the shop says so |
| `orillacart_shipment_booked` | order number, shipment id, who carries it, its number: a courier booked it, or the shop sent it itself |
| `orillacart_shipment_delivered` | order number, shipment id; the order may have others on their way |
| `orillacart_return_status_changed` | order number, return id, its status (`requested`, `approved`, `refused`, `received`, `refunded`), its items: each its `line` (its place in the order's lines, from 0) and `quantity` |
| `orillacart_invoice_issued` | order number, the invoice's number |
| `orillacart_credit_note_issued` | order number, the credit note's number |
| `orillacart_customer_registered` | customer id: they confirmed their email, or the shop made the account |
| `orillacart_customer_deleted` | the id their account had |
| `orillacart_newsletter_changed` | the sign-up's id, whether they are subscribed now: they confirmed it, or left |
| `orillacart_record_fields_changed` | `product`, `order` or `customer`, its id, the id of the add-on, the names of its fields that have another value now: only fields it shares (`shared: true`) |
| `orillacart_product_changed` | product id |
| `orillacart_catalog_items_removed` | product ids, variation ids, option ids |
| `orillacart_stock_changed` | item (`product:12`, `variation:30`, `option:7`), how many could be sold before and after (null: unlimited) |
| `orillacart_price_rules_changed` | the rule's scopes before and after: each its `groups`, `products`, `categories` and `brands` ids (none: everyone, or the whole catalog) |
| `orillacart_tax_rates_changed` | tax group id |
| `orillacart_settings_changed` | the shop's settings now and before, each a map of all of them by name, with `price_decimals` |
| `orillacart_cart_item_added` | product id, variation id (null for none), how many were added, customer id (null for a guest) |
| `orillacart_cart_item_changed` | product id, variation id, the new quantity, the previous one, customer id |
| `orillacart_cart_item_removed` | product id, variation id, the quantity it had, customer id |
| `orillacart_order_paid` | order number |
| `orillacart_product_viewed` | product id, customer id (null for a guest); not for pages a page cache serves: count those in the browser (below) |

A note an add-on or a script writes on an order is deleted when the order's customer is erased, as everything anybody
wrote on it is: keep nothing there that must stay.

Those of shipments, returns, invoices and customers came with version 42:

- A withdrawal is a return too: `requested`. A refund on its way says nothing until it is done.
- A shipment a courier was asked for and has not booked is not told; nor is one cancelled, nor one coming back, which
  is a note on the order.
- Test orders are told like any other (`OrderSummary::$test` says which they are), but they take no invoice, so their
  invoices never are. `CustomerSummary::$test` marks test customers.
- An account made in WordPress and not through the shop is WordPress's `user_register` action. Every deleted account is
  told, a staff member's too, and may be told twice: forgetting twice is forgetting.
- No event carries a name, an email or an address: read them by the id, while they are there.

A class of the add-on's own can hear of them by an attribute instead (version 39). `Event\ShopEvent` lists the events,
so a misspelt one is an error in your editor:

```php
use OrillaCart\Extension\Event\{OnEvent, ShopEvent};

final class Appointments
{
    public function __construct(private Calendar $calendar) {}

    #[OnEvent(ShopEvent::OrderPaid)]
    public function book(int $order): void { … }
}

add_action('orillacart_extensions', static function (OrillaCart\Extension\Registry $registry): void {
    $registry->add(Appointments::class, static fn(): Appointments => new Appointments(new Calendar()));
    $registry->keepsNoPersonalData();
});
```

The method takes the event's values in the order above, as many as it needs. The shop asks for the object the first
time something happens, at most once a request, and never if nothing does; make it with `new` or take it from a
container of your own. The handlers are connected when add-ons register, by `wp_loaded`: hook the WordPress action
itself for what may happen earlier in a request. A library's attributes, such as Symfony's, tell the shop nothing.

### Being asked before a change

Before a few changes that cannot be taken back, the shop asks the add-ons (version 42). A method says yes with null, or
no with the reason the shop manager reads:

```php
use OrillaCart\Extension\Event\{Asked, Question};

#[Asked(Question::DeleteOrder)]
public function mayDelete(int $order): ?string
{
    return $this->hasAppointment($order) ? __('An appointment was booked with this order: cancel it first.', 'bookings') : null;
}
```

| question | the method gets | asked when |
|---|---|---|
| `Question::PlaceOrder` | order number | an order is being placed, by a customer or by staff: take here what your adjuster promised for it (points, a balance), saved with the order or not at all; since version 43 |
| `Question::DeleteOrder` | order number | someone deletes a cancelled or failed order for good |
| `Question::CancelOrder` | order number | someone cancels an unpaid order |
| `Question::DeleteProduct` | product id | a product is deleted for good, by someone or by WordPress emptying its trash; not when it is put in the trash |

- **Every add-on is asked** until one says no. Then nothing changes.
- **The reason** is shown as it is: plain text, translated by the add-on, up to 300 characters. Say what to do about it.
- **A method that throws counts as a no**: the shop manager is told which class could not answer, and the log says why.
  An add-on left out because it failed while registering is not asked.
- **It returns `?string`**, said in its declaration, and takes the one id. An add-on whose method does not is left out.
- **It is asked inside the change**, while the rows wait: answer from what the add-on keeps. A request to another service
  there is a mistake the shop reports (with `WP_DEBUG` it fails, and so counts as a no). A yes is no promise that the
  change is made, since another add-on may refuse it: act on the event, such as `OrderDeleted`.
- **What works in the background skips what is refused** and goes on: a product an add-on keeps stays in the trash, and
  WordPress asks again the next day.
- **Never asked about**: erasing a person's data, a refund, an order whose payment failed, was given up or never came,
  one whose customer withdrew from the purchase, and removing test orders or sample products.
### Events of your own

An add-on tells others of its own events as the shop does (version 42). Say once what the event is and what it gives,
then announce it when it happens:

```php
use OrillaCart\Extension\Event\EventDeclaration;

add_action('orillacart_extensions', static function (OrillaCart\Extension\Registry $registry): void {
    $registry->event(new EventDeclaration('bookings_appointment_made', 'A customer booked an appointment.', [
        'appointment' => 'int',
        'order' => '?int',
    ]));
    $registry->add(Appointments::class, static fn(): Appointments => new Appointments($registry->events()));
    $registry->keepsNoPersonalData();
});

// In Appointments, once the appointment is kept:
$this->events->announce('bookings_appointment_made', ['appointment' => $id, 'order' => $order]);
```

Another add-on listens by the name, and a script extension with `on addon_bookings_appointment_made`:

```php
use OrillaCart\Extension\Event\OnAddOnEvent;

#[OnAddOnEvent('bookings_appointment_made')]
public function note(int $appointment, ?int $order): void { … }
```

- `#[OnAddOnEvent(OnAddOnEvent::ANY)]` hears of every add-on's events, for what passes them on: the method takes the
  event's name and its values by name, `(string $event, array $values)`. `$registry->events()->declared()` lists what the
  active add-ons declare, for a list to choose from.
- Which add-on registers first does not matter. While the add-on that declares an event is switched off, its listeners
  are never called, and work as before otherwise.
- A name is unique in the shop, so begin it with your add-on's: an add-on that declares another's is left out, whole.
  It is never one of the shop's: the WordPress action is `orillacart_addon_bookings_appointment_made`.
- A value is an `int`, `float`, `string`, `bool` or `array` (of these and `null`), with `?` before one that may be null.
  Announcing gives each by its name; one missing, not declared or of another kind is a `\LogicException`, and nobody is
  told. So is an event no active add-on declares, and one announced while add-ons still register.
- Announced while the shop saves something, it is heard once that is saved, and not at all if it is not. A listener that
  fails is logged and stops no one, and `background: true` puts it in the queue, as for the shop's events.
- Say which values are the order and the customer it is about, for who acts on it for them: they are the values called
  `order` and `customer`, or those you name (`new EventDeclaration(…, order: 'booking_order', customer: 'guest')`, `customer`
  since version 71).
- An event is a promise: change it only by adding values at the end. Every add-on and script extension may listen,
  whatever it is allowed to read, so give ids and never a name, an email or an address.

### Work in the background

Whatever is slow or calls another service belongs in the shop's queue, not in a shopper's request (version 40). Three
attributes put it there, on the public methods of a class given to `add()`:

```php
use OrillaCart\Extension\Background\{Every, Interval, Job};

#[OnEvent(ShopEvent::OrderPaid, background: true)]
public function book(int $order): void { … }

#[Job('bookings_remind')]
public function remind(int $booking): void { … }

#[Every(Interval::Daily)]
public function tidy(): void { … }
```

- **An event** in the background is heard just after the request it happened in, or by a worker.
- **A job** runs when the add-on pushes it: `$registry->jobs()->push('bookings_remind', [$booking], $at, $key)`. `$at` is
  the moment it waits for, and may be left out. With a `$key` only one job of it waits: pushed again, it takes the newer
  arguments and the sooner time (while it runs, the time given, so a job may push itself for later), and `cancel('bookings_remind', $key)` takes it back. A job's name is unique in the shop;
  an add-on that takes another's is left out, since it would run the other's work. When what jobs are about is deleted,
  `forget('bookings_remind', 'booking', $booking)` takes back every waiting one given that value for that parameter
  (version 42).
- **A schedule** runs once in each period: hourly, twice a day, daily or weekly. The shop looks once an hour.
- Arguments are numbers, texts, true or false, null and lists of them, up to 128 KB. Give ids, and read the rest when it
  runs: it may have changed.
- One that throws is tried again after 1, 4, 16 and 60 minutes, then waits among the failed jobs (Shop → Background
  jobs), where the shop manager retries it. So work may run twice: ask the other service with the same reference, or note
  what is done.
- `throw new GiveUp('Booking 7 is gone.')` (version 42) when trying again cannot help: it fails at once, with those words.
- The jobs screen says which job it is, with those of its arguments the job names (version 42):
  `#[Job('bookings_remind', shows: ['booking'])]`. Staff who may only look read them, so name ids and figures, never an
  address or a key. A job that holds what the shop was asked to forget says `keepFailed: false`: failed for good, it is
  dropped and only the log says so. The log and the failed jobs hold what you throw: put no address in it either.
- A job of an add-on that is switched off fails, and says so.
- The shop does not know what a job was given, so an erasure leaves your jobs alone. Take back those about the person,
  waiting and failed ones alike, when you erase what you keep of them: `Jobs::forget()` or `forgetWith()`.

| filter | value | arguments |
|---|---|---|
| `orillacart_verify_request` | `true`; a `WP_Error` (or `false`) refuses one of the shop's public forms with its message, as a captcha does | the form (`accounts`, `account_links`, `coupons`, `checkout`, `session`), what it sent |
| `orillacart_rate_limits` | `{form: [how many, in seconds]}` each address and each cart may send; a limit of the shop's left out or broken keeps the shop's own (raise it to loosen it), an add-on's is `addon:` and its name (`rateLimit()`) | |
| `orillacart_email_attachments` | file paths | email kind, order number |
| `orillacart_email_headers` | header lines | email kind, order number |
| `orillacart_template_paths` | template folders an add-on brings | |
| `orillacart_address_format` | a country's address layout | country code |
| `orillacart_product_structured_data` | the schema.org Product a product's page gives search engines; empty leaves it out | product id |
| `orillacart_seo_plugin_active` | whether an SEO plugin writes Open Graph tags, so the shop's are left out (Settings → Storefront: unless an SEO plugin adds them) | |

The page slots above are actions too.

### Routes

A method answers a route of the site's REST API with an attribute (version 41):

```php
use OrillaCart\Extension\Rest\{Access, Refused, Request, Route};
use OrillaCart\Extension\Staff\StaffRight;

final class Appointments
{
    #[Route('GET', '/bookings/slots/{day}', Access::Anyone)]
    public function slots(Request $request): array { return $this->freeOn($request->params['day']); }

    #[Route('DELETE', '/bookings/appointments/{id}', 'bookings_manage')]
    public function cancel(Request $request): void
    {
        $this->remove((int) $request->params['id']) || throw new Refused(__('There is no such appointment.', 'bookings'), 404);
    }
}

$registry->staffRight(new StaffRight('bookings_manage', __('Bookings', 'bookings'), __('Moves and cancels appointments.', 'bookings')));
$registry->add(Appointments::class, static fn(): Appointments => new Appointments());
```

The first is at `/wp-json/orillacart/v1/addons/bookings/slots/2027-01-15`.

- **The path** starts with the add-on's own name, and may be the name alone (version 42). A `{name}` takes one part of it, or
  a piece of one (`/bookings/{day}.{kind}`), and begins with a letter.
- **Who may call it** is always said: `Access::Anyone`, `Access::Server` (another machine: below), `Access::Customer` (whoever is logged in: give them only what is
  theirs, by `$request->userId`), one of the shop's rights (`Access::ViewOrders`…), `Access::FullManager`, or the name of a
  staff right of the add-on's. The shop checks it before the method runs.
- **What changes something** is not a GET. It needs WordPress's REST nonce (`X-WP-Nonce`), as the shop's own routes do; a
  visitor's page takes one from `GET /session` and sends it as `X-OrillaCart-Nonce`. What anyone may change passes the
  site's human check, and one caller may do it 1,200 times in ten minutes (`addon_public` in
  `orillacart_rate_limits`). A route sets a lower limit of its own with `limit: 20`: do so where a code could be guessed. One that
  counts its callers with a limit of the add-on's own (`limits()`, above) says `countsItself: true` (version 42): the shop then
  counts none, and still does its human check.
- **Another server's call**, such as a webhook's, has no page of the site to take a nonce from: say `Access::Server` (version
  72). No nonce is asked and no human check is made; `$request->userId` is null and there is no shopper's cart. One caller may
  call 1,200 times in ten minutes, or as often as `limit` says. Anyone can reach the address, so check the signature in
  `$request->headers` over `$request->raw`, or the key it brings, before anything else.
- **The answer** is what the method returns, as JSON; nothing returned is an answer without content. `Refused` tells the
  caller why not: `new Refused($words, 409, 'bookings_taken', ['day' => $day])` gives a status, a code for programs, and what
  else they need (version 42). `retry_after`, in seconds, is sent as the header `Retry-After` too, and `violations`, a list of
  `['field' => …, 'message' => …]`, is shown beside a form's fields. Anything else thrown is logged, and the caller is told only that something went wrong.
- `$request` holds what was sent, not checked: `params`, `query`, `body`, `raw`, `headers`, and since version 42 `files`
  (below) and `readOnly`.

Since version 42 a route says more, and answers with more than JSON:

```php
use OrillaCart\Extension\Assistant\{AssistantTool, Tool};
use OrillaCart\Extension\Rest\Answer;

#[Route('GET', '/bookings/appointments/{id}/calendar', 'bookings_manage', patterns: ['id' => '\d+'], keys: true)]
public function calendar(Request $request): Answer
{
    return Answer::file($this->ics((int) $request->params['id']), 'appointment.ics');
}

#[Route('POST', '/bookings/appointments/{id}/move', 'bookings_manage', patterns: ['id' => '\d+'])]
#[Tool('bookings_move', 'Move an appointment', 'Moves an appointment to another day and emails the customer.', [
    'type' => 'object',
    'properties' => ['id' => ['type' => 'integer'], 'day' => ['type' => 'string', 'format' => 'date']],
    'required' => ['id', 'day'],
    'additionalProperties' => false,
], risk: AssistantTool::CUSTOMERS, describe: 'sayMove')]
public function move(Request $request): array { … }

public function sayMove(array $arguments): string { return sprintf('Moves appointment %d to %s.', …); }

// Known only at run time, so by the registry:
$registry->route(new Route('GET', '/bookings/feeds/' . $name, Access::Anyone), fn(Request $request): array => $this->feed($name));
```

- **`patterns:`** says what a `{name}` may be, as a regular expression of the whole of it; any other path is a 404. `'.+'`
  takes slashes too. It is held against the path as sent and as decoded, so leave it out where spaces or accents may come.
- **API keys** and WordPress's application passwords may not call a route unless it says `keys: true`. Then each key calls it as far as its role goes, and one that
  only reads never reaches what changes something: a route that is no GET and yet only works something out says
  `changes: false`, and a GET that would write asks `$request->readOnly` first.
- **`Answer`**: `json($data, 201)`, `text()`, `file($contents, $name)`, which the browser saves and never shows, and
  `redirect($url)`, to the site itself or a host the site allows (WordPress's filter `allowed_redirect_hosts`), or over https
  to one of `hosts:`, a list you wrote in the code, never one that comes from the request. A redirect is
  for a visitor's browser: a caller who is logged in gets a 409 instead. `withHeader()` sets `Cache-Control` (left out for who
  is logged in), `Content-Language`, `ETag`, `Last-Modified`, `Retry-After`, or a header of your own named `X-Addon-…`.
- **Files** of a form come in `$request->files['photo']`, with `name`, `path` and `size`. They arrived whole, and are gone when
  the request ends. Check what is in them: the name is only what the sender says.
- **The assistant** may not use a route unless a `#[Tool]` says so; only staff's routes can. The owner finds it under the
  add-on's name, the first part of the path in words ("parcel-co" is Parcel Co). It waits for their yes by its `risk:`:
  `DELETING` for a DELETE and `CHANGES` for any other change when it names none. One that needs no yes says why with
  `unasked:`. `describe:` tells the owner what one call would do; an `AssistantTool` does the same by implementing
  `DescribesCalls`. Words of somebody else in it, such as a name, go through `Told::line()`, which keeps them on one line,
  so they cannot pass for a line of yours; a file sent with the call is read with `Told::file()`, as the call reads it.
  Where the call would be refused whatever the owner says, it throws `ToolRefused` and nobody is
  asked. The tool works for the assistant's key though the route is closed to keys elsewhere. One
  that takes the form's field `file` says `file: true`; one that runs code somebody wrote has the risk `AssistantTool::CODE`,
  which asks whenever the owner is asked about any risk.

A **staff right** of the add-on's own shows on Settings › Advanced › Staff roles beside the shop's. Only full managers
hold it until the owner gives it to a role. The add-on's admin screens name it too (below); elsewhere it asks WordPress:
`current_user_can('orillacart_addon_bookings_manage')`. A role keeps the right while the add-on is switched off.

### Admin screens

A screen of the add-on's own in the Shop menu, before System (version 42):

```php
use OrillaCart\Extension\Admin\AdminScreen;

$registry->adminScreen(new AdminScreen(
    id: 'bookings_calendar',
    title: __('Appointments', 'bookings'),
    access: 'bookings_manage',
    script: plugins_url('admin/calendar.js', BOOKINGS_FILE),
    dependencies: ['wp-element', 'wp-components', 'wp-api-fetch', 'wp-i18n'],
    version: '1.4.0',
));
```

With `settings: true` the screen is one of Shop › Settings instead, in the last group of the list beside them, under the
right it names; the shop prints its heading and that list. With `ownHeading: true` its script draws both itself, from `window.orillacartAdmin` (`page`, `group`,
`tabs`, `hosts`, `rights`, `read_only`).

`BOOKINGS_FILE` is the plugin's main file (`__FILE__` there). The shop prints the heading and an empty element,
`orillacart-addon-` and the screen's id; the script fills it and calls the add-on's own routes, here a GET
that lists the appointments and the DELETE above:

```js
const { createElement: el, createRoot, useEffect, useState } = wp.element;
const { Button, Notice } = wp.components;
const { __ } = wp.i18n;
const path = '/orillacart/v1/addons/bookings/appointments';

function Calendar() {
	const [ appointments, setAppointments ] = useState( [] );
	const [ problem, setProblem ] = useState( '' );
	const load = () =>
		wp.apiFetch( { path } ).then( setAppointments ).catch( ( error ) => setProblem( error.message ) );
	const cancel = ( id ) =>
		wp.apiFetch( { path: `${ path }/${ id }`, method: 'DELETE' } )
			.then( load )
			.catch( ( error ) => setProblem( error.message ) );
	useEffect( () => void load(), [] );

	return el( 'div', null,
		problem && el( Notice, { status: 'error', isDismissible: false }, problem ),
		el( 'ul', null, appointments.map( ( { id, name } ) =>
			el( 'li', { key: id }, name, ' ',
				el( Button, { variant: 'secondary', onClick: () => cancel( id ) }, __( 'Cancel', 'bookings' ) ) ) ) )
	);
}

createRoot( document.getElementById( 'orillacart-addon-bookings_calendar' ) ).render( el( Calendar ) );
```

- **Who may open it** is said as a route's is: one of the shop's rights (`Access::ViewOrders`…), `Access::FullManager`, or
  a staff right of the add-on's, registered first. `Access::Anyone`, `Access::Server` and `Access::Customer` are refused. Staff who hold only
  that right see the Shop menu with this screen alone. The screen's right does not guard the data: each route names its own.
- **A right by WordPress's name**, to ask `current_user_can()` yourself: `Access::ViewOrders->capability()`.
- **The files** are on this site, by the address `plugins_url()` gives. They load on this screen only, with the styles of
  WordPress's components; `style:` adds a stylesheet of the add-on's. A script built with `@wordpress/scripts` has its
  `dependencies` and `version` in the `.asset.php` beside it. `wp-api-fetch` sends the nonce by itself.
- **What the user may do** beyond opening the screen is best told by the route that loads its data, such as
  `'may_cancel' => current_user_can('orillacart_addon_bookings_manage')`.
- **The script's translations**: call `wp_set_script_translations('orillacart-addon-bookings_calendar', 'bookings', $folder)`
  on `admin_enqueue_scripts` at priority 20; the script's handle is the element's id.
- `menuTitle:` is a shorter title for the menu. Two screens cannot share an id: the add-on that comes second is left out.

A page PHP prints needs none of this: use WordPress's `add_submenu_page('orillacart', …)` on `admin_menu` at priority
20, once the Shop menu is there, with the capability `orillacart_addon_bookings_manage`, or `manage_orillacart` for full managers.
### What your add-on keeps

An add-on keeps its data in the shop's own store (version 42): fields of its own on the shop's products, orders and
customers, and objects of its own, such as appointments. It needs no table, no SQL and no code for a person's export and
erasure. Say what you keep, once, in the callback:

```php
use OrillaCart\Extension\Data\{Field, Kind, ObjectQuery, ObjectType, RecordField, ShopRecord, Store, StoreDeclaration};

final class Appointment
{
    public function __construct(
        public readonly int $order,
        public readonly DateTimeImmutable $startsAt,
        public int $seats = 1,
        public string $note = '',
    ) {}
}

final class Appointments
{
    public function __construct(private Store $store) {}

    public function book(int $order, DateTimeImmutable $at): int
    {
        $kept = $this->store->objectsOf(Appointment::class)->create(new Appointment($order, $at));
        $this->store->setFields(ShopRecord::Order, $order, ['gate' => 'B2']);

        return $kept->id;
    }

    /** @return list<Appointment> */
    public function next(): array
    {
        $page = $this->store->objectsOf(Appointment::class)->query(
            new ObjectQuery(['startsAt >=' => new DateTimeImmutable()], orderBy: 'startsAt', limit: 20),
        );

        return array_map(static fn($kept): Appointment => $kept->data, $page->objects);
    }
}

add_action('orillacart_extensions', static function (OrillaCart\Extension\Registry $registry): void {
    $store = $registry->store(new StoreDeclaration('bookings', __FILE__, __('Bookings', 'bookings'), [
        new RecordField(ShopRecord::Order, 'gate', Kind::Text, __('Gate', 'bookings'), edited: true),
        new RecordField(ShopRecord::Product, 'room', Kind::Choice, __('Room', 'bookings'), of: ['Blue', 'Red'], edited: true, themes: true, filter: 'Room'),
    ], [
        new ObjectType('appointment', [
            new Field('order', Kind::Order),
            new Field('startsAt', Kind::Date, indexed: true),
            new Field('seats', Kind::Number),
            new Field('note', Kind::Text),
        ], Appointment::class),
    ]));
    $registry->add(Appointments::class, static fn(): Appointments => new Appointments($store));
    $registry->keepsNoPersonalData();
});
```

- **The name** (`bookings`) is the add-on's for good: lowercase letters and digits, unique in the shop. A second add-on
  of the name is left out. `__FILE__` is the plugin's main file, so call it there.
- **The kinds**: `Text` (up to 2000 characters, or the field's `longest`), `Number`, `Bool`, `Date` (a
  `DateTimeImmutable`, kept to the second and given back in UTC), `Day` (`'2026-12-24'`), `Money`
  (`['amount' => '12.50', 'currency' => 'EUR']`; a query compares it with an amount, `'12.50'`), `Choice`, `List` and
  `Map` (plain values, up to 64 KB). Every value is checked against the declaration; one that does not fit is an
  `InvalidArgumentException`, and nothing is saved.
- **`Order`, `Product` and `Customer`** hold an id of the shop's, which must be there. The object belongs to that record:
  it goes when the order or product is deleted for good, or the person is erased.

**Fields on the shop's records** are the add-on's alone until it says otherwise:

| It says | Then |
| --- | --- |
| `shown: true` | Staff see it in the "Extensions" section of the record's screen, and it is in the REST answers to staff, under `extensions.bookings` |
| `edited: true` | Staff who may change the record change it there too (it is shown then) |
| `themes: true` | The shop's templates may print it, for anyone to read: `{{ ext.bookings.product.room }}`, and `.order` in an order's emails |
| `filter: 'Room'` | Products only: the owner can offer it to shoppers as a search filter of that name. It is one name in every language, so it is not translated |
| `shared: true` | Other add-ons may read it (version 71), such as to group customers by it. Not a list or a map |

**What others share** is in `$registry->sharedFields()`: `on(ShopRecord::Customer)` lists the fields the active add-ons and
script extensions share, each with its `key` (`skincare.skin_type`), title, kind and choices; `of()` answers those of one
record, and `values()` one field of many records, a page of up to 500 at a time. The action
`orillacart_record_fields_changed` tells of each that gets another value. A copy you keep of a person's is yours to export
and erase (`personalData()`).

A field may also have a line of `help`, a `default` shown while nothing is set, and a `check` of its own for what staff
type: a function that answers the value to keep, or throws an `InvalidArgumentException` whose message staff read.

A plugin and a script extension of one name keep their data apart, but only the plugin's fields are shown; the log says so.

**Objects** come back as a `KeptObject`: the `id`, `version`, `createdAt`, `updatedAt`, and your object as `data`.

```php
$appointments = $store->objectsOf(Appointment::class);
$kept = $appointments->find($id);                                // null when there is none
$kept = $appointments->update($kept, ['note' => 'By the window']); // or a whole Appointment
$appointments->increment($kept->id, 'seats', 2);
$appointments->count(['order' => 17]);
$appointments->delete($kept->id);
```

- **The class** has a public property for each field, of its name and type, and no other. The constructor takes fields, or
  what is optional. A class that does not fit is refused when the add-on registers. Without a class in the `ObjectType`,
  `$store->objects('appointment')` gives and takes arrays.
- **`update()`** takes the object as you read it. When someone changed it since, it throws `ChangedMeanwhile`: read it again
  and change that. `increment()` needs no reading: two at once both count.
- **`$store->increment(ShopRecord::Customer, $id, 'points', -20)`** adds to a number field of a shop's record, one at a
  time however many ask at once, and says what it is now: below 0, there was not enough, so throw and nothing is saved.
- **`locked()`** reads an object and holds it until the transaction ends, so nobody changes it in between:
  `$transactions->run(fn() => $appointments->update($appointments->locked($id), ['seats' => 3]))`.
- **`inTurn()`** is for one object per thing (since version 51): look for it and make it when there is none, and of two
  that ask at once the second finds the first's. The look belongs inside:
  `$appointments->inTurn(fn() => $appointments->query(new ObjectQuery(['code' => $code]))->objects[0] ?? $appointments->create($new))`.
- **A query** goes by the `indexed` fields, the orders, products and customers named, and `id`, `created_at` and
  `updated_at`, with `=`, `!=`, `<`, `<=`, `>`, `>=`, `in` and `not in` (up to 100 values), all of which must hold; `null`
  is what is empty. Texts compare as the database does, letter case aside. A page holds up to 200; give its `next` as the
  `after` of the next query. A field indexed in a later version finds the older objects too.
- **A field added later** is empty in the objects kept before: its property takes null or has a default. The values of a
  field you no longer declare stay in the store, unseen.
- **Every change is saved with the shop's**: it joins the transaction open now, or runs in one of its own. To save several
  together, use `$registry->transactions()->run()` (below).
- **Personal data**: an object that names a customer or an order (`Kind::Customer`, `Kind::Order`) and the fields on them are
  in their export and go with their erasure. Nothing is looked for in texts: an object that holds an email, a name or a
  phone number and names neither is yours to give and to erase, with `personalData()`.
- **To try something and keep none of it**, throw an exception of your own inside `$registry->transactions()->run()` and
  catch it outside.
- **When the plugin is deleted** in WordPress, its data goes if the owner chose "Remove all shop data when the plugin is
  deleted", and is kept for its return otherwise.

**Parts** (since version 42). A plugin that has things of its own which each keep data, such as the forms of a plugin for
forms, gives each a part of its store. No part sees another's data, or the plugin's own, and each can be forgotten alone.

```php
$form = new StorePart('contact', __('Contact form', 'forms'), objects: [
    new ObjectType('entry', [new Field('email', Kind::Text, indexed: true), new Field('sent', Kind::Day)]),
]);
$store->part($form)->objects('entry')->create(['email' => 'ada@example.com', 'sent' => '2026-12-24']);
$store->part($form)->index();  // after a field is indexed anew: the entries kept before are found by it too
$store->part($form)->forget(); // the form was deleted, and all it kept with it
```

Fields that parts have on the shop's records are shown when the declaration's `parts:` names a `StoreParts`: `parts()` says
which are on now, `titles()` what each is called, those switched off too, for a person's export. OrillaCart Extensions keeps
each script's data as such a part.

### Tables of your own

What the store does not do needs a table: a rule that no two rows are alike, reports that join or sum much, rows over
64 KB, or millions of them. An add-on that needs database tables gives the shop numbered steps of SQL, first thing in its callback, and gets back
what reads and writes them (version 42). It needs no library for it:

```php
use OrillaCart\Extension\Data\Tables;

add_action('orillacart_extensions', static function (OrillaCart\Extension\Registry $registry): void {
    $db = $registry->tables(new Tables('bookings', __FILE__, [
        1 => 'CREATE TABLE {appointments} (
            id INT AUTO_INCREMENT PRIMARY KEY,
            order_id INT NOT NULL,
            starts_at DATETIME NOT NULL,
            INDEX order_id (order_id)
        )',
        2 => 'ALTER TABLE {appointments} ADD note VARCHAR(200) NULL',
    ]));
    $registry->add(Appointments::class, static fn(): Appointments => new Appointments($db, $registry->transactions()));
    $registry->personalData(new BookedPeople($db));
});
```

- **The name** (`bookings`) is the add-on's for good: lowercase letters and digits, unique in the shop. A second add-on
  with the same name is left out. `__FILE__` is the plugin's main file, so call it there.
- **`{appointments}`** is a table of the add-on's, in steps and in later queries: the shop writes its full name on this
  site, `wp_orillacart_addon_bookings_appointments`. The add-on's name and the table's are at most 32 characters
  together. `$db->table('appointments')` answers the full name.
- **A step** is one statement on one of these tables: `CREATE TABLE`, `ALTER TABLE`, `DROP TABLE`, `CREATE INDEX`,
  `INSERT INTO`, `UPDATE` or `DELETE FROM`. A `CREATE TABLE` ends with its bracket; the shop adds the engine and the
  site's character set. MySQL cannot take back half of a change, so what must succeed apart is a step of its own.
- **Steps are only added**, never changed or taken out: a site that has run one never runs it again. When one says
  something else than when it ran, the shop's log says so.
- **When they run**: the first time anyone reaches a site that has not run them, once the shop's own tables are up to
  date. On a network each site runs its own; the shop also goes through the quiet ones for an add-on that is on for the
  whole network. When all are done it costs nothing more to register. `wp orillacart migrate` (and `--network`) runs them too.
- **A step that fails** leaves the add-on out, all it registers with it, until it succeeds: do not catch what `tables()`
  throws. The shop works on; Site Health, Home and Shop → Status say what failed. It goes on from that step after ten
  minutes, at once when a new version of the add-on changes the step, or with `wp orillacart migrate`.
- A step that changes rows may run twice when the server stops in the middle of it: write it so that it may
  (`UPDATE {appointments} SET note = '' WHERE note IS NULL`).
- **When the plugin is deleted** in WordPress, its tables go if the owner chose "Remove all shop data when the plugin is
  deleted"; otherwise they are kept for its return, as the shop's own are. Files removed by hand tell WordPress nothing,
  so those tables stay. When the shop itself is deleted with its data, they go with it.
- Refer to orders, products and customers by their ids, without a foreign key.

`$db` runs plain SQL. A value is never written into it but given beside it, for a `?` or a `:name`:

```php
$id = $db->insert('appointments', ['order_id' => $order, 'starts_at' => $at]);
$db->execute('UPDATE {appointments} SET note = ? WHERE id = ?', [$note, $id]);
$rows = $db->rows('SELECT * FROM {appointments} WHERE order_id IN (:orders) AND starts_at > :now', ['orders' => [7, 9], 'now' => $now]);
```

A moment (`DateTimeImmutable`) is kept in UTC; read it back as `new DateTimeImmutable($row['starts_at'], new DateTimeZone('UTC'))`.
MySQL cuts a text longer than its column without a word, so check lengths first. Use `$db`, not `$wpdb`, for these tables: on
a site whose tables are spread over several servers `$wpdb` may write elsewhere than the shop's transaction runs, and
where `$db` throws, `$wpdb` only answers `false`: after a deadlock what it wrote next would be kept on its own. Use the
`$db` given in the callback, and do not keep it in a static property: on a network each site gets its own.

### Saving together with the shop

What must be saved with a change of the shop's, or not at all, goes in one transaction (version 42):

```php
$registry->transactions()->run(static function () use ($registry, $db, $order): void {
    $db->insert('appointments', ['order_id' => $order, 'starts_at' => $at]);
    $registry->orders()->mark($order, 'bookings_booked');
});
```

- When the work throws, nothing in it is saved, and what it threw goes on to whoever called `run()`. So throwing on
  purpose undoes everything, what the shop's services changed inside too.
- Inside another transaction it joins that one. A throw you catch in between undoes that part alone.
- `onceSaved($work)` runs something only once all of it is saved, such as a request to another server; `afterwards($work)`
  runs it whether it was saved or not, such as counting a failure. Both run at once when no transaction is open.
- **Nothing leaves the shop inside**: no request to another server, no file. Ask first, or after `run()` returned, or
  push a job. Mail sent through `$registry->emails()` is queued and goes with the rest. Placing an order
  (`orderCreation()`) may ask couriers and tax services, so do it outside.
- Keep it short: other work waits for the rows it changed. When the database gives the work up for other work on the
  same rows, `run()` throws and nothing is saved; try again later.
- The shop's events (`#[OnEvent]`) are heard after its change is saved, so a handler cannot join that change. One that
  must not be lost runs with `background: true`: it is tried again until it succeeds.

### Personal data

What an add-on keeps of people must be in the answer when someone asks the shop for their data, and go when they ask to
be forgotten (Tools → Export and Erase Personal Data). The shop does it by itself for what is in its store (`store()`,
above) under a customer or an order. An add-on that keeps any elsewhere, in a text of a record, a table of its own, a waiting
job or with a service, registers who holds it (version 42); one that keeps none says so with `keepsNoPersonalData()`
(version 54):

```php
use OrillaCart\Extension\Privacy\{HoldsPersonalData, PersonalRecord};

final class BookedPeople implements HoldsPersonalData
{
    public function __construct(private Database $db) {}

    public function id(): string { return 'bookings'; }

    public function export(string $email, ?int $customerId, array $orders): array
    {
        return array_map(
            static fn(array $row): PersonalRecord => new PersonalRecord(__('Appointments', 'bookings'), [__('Note', 'bookings') => (string) $row['note']]),
            $this->db->rows('SELECT note FROM {appointments} WHERE email = ? OR order_id IN (?)', [$email, $orders]),
        );
    }

    public function erasePerson(string $email, ?int $customerId): void
    {
        $this->db->execute('DELETE FROM {appointments} WHERE email = ?', [$email]);
    }

    public function eraseOrder(int $order, string $email): void
    {
        $this->db->execute("UPDATE {appointments} SET email = '', note = '' WHERE order_id = ?", [$order]);
    }
}

$registry->personalData(new BookedPeople($db));
```

- **`export()`** is asked once, for everything: by the email, the account if there is one, and the numbers of all the
  person's orders. Records of one group stand together in the file.
- **`erasePerson()`** is called once for a request, and **`eraseOrder()`** for each of the person's orders, with the email
  that order had. When the shop takes the customer out of a single order, only `eraseOrder()` is called. Find what to
  forget there by the order: its email is what the buyer typed, and may be somebody else's who asked for nothing.
- Both run in the shop's transaction with its own erasure, all of it or nothing. So write through `$db`, and send nothing.
- **A service elsewhere** that keeps something of the person is asked before that (version 55): implement `ErasesFirst`, call it in
  `eraseFirst()`, which runs outside the transaction. The shop erases its own part only once every add-on's returned. Throw
  when the service did not forget; `NotErased` names the part of yours that did not.
- **For a privacy request the shop tries again by itself**, over several days, until everybody has forgotten the person, and
  whoever asked for it reads who did not. So each of these methods may be called for a person already gone from your side.
- **Jobs you gave something of the person** are yours to take back, waiting and failed ones:
  `$registry->jobs()->forget('bookings_remind', 'email', $email)`, or `forgetWith()` for several values at once.
- **One that throws** ends the request: the export is not made, or nothing of that step is erased. Whoever handles it is
  told which add-on it was, the log says why, and the request stays open to be tried again. An add-on left out because
  its tables are not ready holds a request up in the same way, since nobody could say what it holds. So both methods may
  be called again for the same person or order.
- **Deleting an account** calls `erasePerson()` too, before WordPress deletes the user: one that throws stops the deletion.
- **Do not search free text for people.** You would find some of them. Keep a text about a person where you know whose it is,
  or empty it at every erasure.
- There is no way to refuse an erasure. What the law makes you keep, keep without the person's details.
- **While your plugin is switched off** the shop erases nobody, gives no export and lets no account be deleted: the message
  names your plugin, and the owner switches it on or deletes it. The shop remembers this for as long as the plugin's folder
  is there, and forgets it when the plugin runs and says `keepsNoPersonalData()`. When it is deleted, delete what it kept.
- **On a network**, deleting an account asks every site's shop from one request, which loads only the plugins of the site it
  began on. A plugin that is on for another site alone holds the deletion up; on for the whole network, it is asked for each.

### Events in the browser

The storefront script fires events on `document` as shoppers go, for analytics and marketing add-ons, each with
the event's data as Google Analytics 4 names it (`currency`, `value`, `items` of `item_id`, `item_name`,
`item_variant`, `price` and `quantity`):

| event | when |
|---|---|
| `orillacart:view_item` | a product's page shows |
| `orillacart:add_to_cart` | a product goes in the cart, from its page or a list |
| `orillacart:begin_checkout` | the checkout shows the cart |
| `orillacart:purchase` | the receipt of an order placed shows, once per browser (with `transaction_id`, `tax`, `shipping`, `coupon`) |

```js
document.addEventListener( 'orillacart:purchase', ( event ) => {
	myPixel.track( 'Purchase', { value: event.detail.value, currency: event.detail.currency } );
} );
```

With Settings → Storefront → "Send the shop's events to Google Tag Manager", the same events are also pushed to
`window.dataLayer` as GA4 ecommerce events (`{ event: 'add_to_cart', ecommerce: { … } }`).

WordPress's own `registration_errors` is left to the wp-login.php form: captcha plugins on it expect that form's
fields and would refuse every shop sign-up. The shop's forms carry a field people never see, `orillacart_website`:
what comes with it filled in is refused, before `orillacart_verify_request` is asked. Signing up never says whether
the email has an account: the link to make it, or word that it has one, goes to the email.

## Webhooks

Shop → Integrations sends webhooks: each event a webhook listens to is POSTed to its address as JSON, by the
background jobs, and tried again (up to six times over about a day) until the address answers 2xx. The delivery is
queued inside the transaction of the change it tells of, so a change that is saved is always announced and one
rolled back never is:

```json
{ "id": "6f1c…", "topic": "order.placed", "created_at": "2026-10-21T08:00:00+00:00", "data": { "order": { … } } }
```

The shop's topics are `order.placed`, `order.paid`, `order.status_changed` (with `status` and `previous_status`),
`order.refunded` (with `amount` and `refunded_in_full`), `order.deleted`, `product.changed` and `stock.changed`
(with `item`, `before` and `after`); orders and products come as the shop's API shows them, as they are when
delivered. `webhook.ping` is the screen's test.

Each request carries `X-OrillaCart-Event` (the event's id, the same on every try), `X-OrillaCart-Topic`,
`X-OrillaCart-Attempt` and `X-OrillaCart-Signature: t=<unix time>,v1=<hex>`: the HMAC-SHA256, with the webhook's
secret, of `<time>.<body>`. Check it, and refuse an old time, before trusting the body:

```php
[$time, $mac] = sscanf( $_SERVER['HTTP_X_ORILLACART_SIGNATURE'], 't=%d,v1=%s' );
$ok = abs( time() - $time ) < 300 && hash_equals( hash_hmac( 'sha256', $time . '.' . $body, $secret ), $mac );
```

**An event of the add-on's own** ([Events of your own](#events-of-your-own)) is a webhook in one step (version 42): say so
where it is declared, and `announce()` does the rest.

```php
$registry->event(new EventDeclaration('bookings_appointment_made', 'A customer booked an appointment.', [
    'appointment' => 'int',
    'order' => '?int',
], webhook: true));
```

- The owner picks it on the webhooks screen by what it says: so say it plainly. Its topic is
  `addon.bookings_appointment_made`, and `data` holds the values by their names: `{ "appointment": 7, "order": 1042 }`.
- It is signed, queued with the change it tells of and tried again as the shop's own are.
- Left out, no webhook can tell of the event: its values would leave the shop, so give ids, and think who may read them.
- **Test orders** are told to no webhook. The value called `order`, when it is an int, is taken for the order's number;
  name another with `order: 'for_order'`.

For what is not an event, an add-on adds topics of its own and sends to them:

```php
add_filter( 'orillacart_webhook_topics', fn( array $topics ) => $topics + [ 'loyalty.points_earned' => 'Points earned' ] );

do_action( 'orillacart_send_webhook', 'loyalty.points_earned', [ 'customer' => 12, 'points' => 50 ] );
```

## Translations

The plugin's text domain is `orillacart`. `npm run i18n:pot` writes `languages/orillacart.pot` from the PHP
code, the built scripts and the Twig templates (a `{# translators: … #}` comment on the line before a string
reaches the translators). The file is not in the repository: translators take it from the release zip's `languages/`,
or write it with that command. Translations shipped with the plugin go in `languages/` as `orillacart-<locale>.mo`
and, for the scripts, the JSON files `wp i18n make-json` writes next to the `.po`.
