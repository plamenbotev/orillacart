<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Notifications;

use OrillaCart\Cart\Application\Dto\AddToCart;
use OrillaCart\Cart\Application\Dto\CartOwner;
use OrillaCart\Catalog\Application\Dto\SaveProduct;
use OrillaCart\Catalog\Application\LowStock;
use OrillaCart\Catalog\Application\StockItemNames;
use OrillaCart\Checkout\Application\Dto\PlacedOrderView;
use OrillaCart\Checkout\Application\Dto\PlaceOrder;
use OrillaCart\Extension\Data\Kind;
use OrillaCart\Extension\Data\RecordField;
use OrillaCart\Extension\Data\ShopRecord;
use OrillaCart\Extension\Data\StoreDeclaration;
use OrillaCart\Extension\Notifications\EmailPart;
use OrillaCart\Extension\Notifications\OwnEmail;
use OrillaCart\Extension\Notifications\ShownEmail;
use OrillaCart\Geography\Application\Dto\AddressData;
use OrillaCart\Notifications\Application\Dto\Email;
use OrillaCart\Notifications\Application\Dto\EmailItemView;
use OrillaCart\Notifications\Application\Dto\EmailPartView;
use OrillaCart\Notifications\Application\Dto\EmailValueView;
use OrillaCart\Notifications\Application\Dto\EmailWords;
use OrillaCart\Notifications\Application\Dto\PreviewEmail;
use OrillaCart\Notifications\Application\Dto\SaveEmail;
use OrillaCart\Notifications\Application\Dto\UpdateEmailLook;
use OrillaCart\Notifications\Application\Dto\UpdateEmailSettings;
use OrillaCart\Notifications\Application\EmailEditor;
use OrillaCart\Notifications\Application\EmailPackages;
use OrillaCart\Notifications\Application\EmailSamples;
use OrillaCart\Notifications\Application\EmailSettingsService;
use OrillaCart\Notifications\Application\EmailTranslations;
use OrillaCart\Notifications\Application\LaidOutEmails;
use OrillaCart\Notifications\Application\LowStockAlerts;
use OrillaCart\Notifications\Domain\EmailKind;
use OrillaCart\Notifications\Domain\EmailNotFound;
use OrillaCart\Notifications\Domain\EmailRuleViolation;
use OrillaCart\Ordering\Application\Dto\ChangeOrderStatus;
use OrillaCart\Payment\Application\Dto\SavePaymentMethod;
use OrillaCart\Platform\I18n\GettextTranslations;
use OrillaCart\Records\Domain\RecordOwner;
use OrillaCart\Shared\Domain\RuleViolation;
use OrillaCart\Shared\I18n\Language;
use OrillaCart\Shared\Security\Capability;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use OrillaCart\Tests\Fixtures\Http\FakeAuthorization;
use OrillaCart\Tests\Fixtures\Notifications\InMemoryAlertedStock;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class EmailEditorTest extends TestCase
{
    private const string SUBJECT = 'Order {order_number} left the workshop';
    private const array PIECES = [
        ['type' => 'heading', 'text' => 'On its way, {first_name}', 'level' => 1],
        ['type' => 'part', 'part' => 'order-items'],
        ['type' => 'button', 'text' => 'See it', 'to' => 'order'],
    ];

    private TestShop $shop;
    private EmailEditor $editor;
    private FakeAuthorization $authorization;

    protected function setUp(): void
    {
        $this->shop = $shop = new TestShop();
        $shop->content->add(20, 'E-book');
        $shop->products->save(20, new SaveProduct('8', 'virtual'));
        $shop->paymentMethods->update('bank_transfer', new SavePaymentMethod('Bank transfer', true));
        $this->authorization = new FakeAuthorization(true, [Capability::SETTINGS, Capability::VIEW_ORDERS], 7);
        $alerted = new InMemoryAlertedStock();
        $alerted->transactions = $shop->transactions;
        $low = new LowStockAlerts(new LowStock($shop->productRecords, new StockItemNames($shop->productRecords, $shop->content), $shop->stock, $shop->stockrooms, $shop->settingsService), $alerted, $shop->emailSettings, $shop->writer, $shop->mail, $shop->logger);
        $samples = new EmailSamples($shop->emails, $low, $shop->cartReminders, $shop->orders, $shop->writer, $shop->site, $shop->clock, $this->authorization, $shop->editableEmails);
        $words = new GettextTranslations(fn(string $english): string => $this->shop->words[$this->shop->languages->current()][$english] ?? $english);
        $this->editor = new EmailEditor($shop->editedEmails, $samples, $shop->emailPreviews, $shop->emailWording, $shop->emailFields, $shop->addOnEmailParts, $shop->mail, $shop->site, $shop->clock, $words, $shop->languages, $shop->contentTranslations, $shop->transactions, $shop->translationPackages, $shop->editableEmails, new LaidOutEmails($shop->editedEmails, $shop->contentTranslations, $shop->transactions, $shop->translationPackages));
    }

    public function testEveryEmailShowsAsItComesAndMayBeSavedAsItIs(): void
    {
        $this->place();
        $emails = $this->editor->all();
        self::assertCount(37, $emails);

        foreach ($emails as $email) {
            $preview = $this->editor->preview($email->name, new PreviewEmail());
            self::assertStringNotContainsString('{', $preview->subject . strip_tags(explode('</head>', $preview->html)[1]), "{$email->name}: every value it names is there");
            self::assertStringStartsWith('[Lamp Shop] ', $preview->subject);
            $content = $this->editor->email($email->name);
            self::assertSame(array_map(static fn($part): string => $part->name, $content->parts), array_keys($preview->parts), "{$email->name}: the editor gets each part it may show");
            $saved = $this->editor->save($email->name, new SaveEmail($content->layout->subject, $content->layout->pieces), 7);
            self::assertEquals($content->default, $saved->layout, "{$email->name}: nothing of it is lost on the way");
            self::assertSame($preview->html, $this->editor->preview($email->name, new PreviewEmail())->html, "{$email->name}: and nothing is missing from it");
        }
        self::assertSame([], array_filter($this->editor->all(), static fn(EmailItemView $email): bool => !$email->edited));
    }

    public function testTheShopsOwnEmailGoesOutUntilItIsReset(): void
    {
        $order = $this->place();

        $saved = $this->editor->save('order-shipped', new SaveEmail(self::SUBJECT, self::PIECES), 7);
        self::assertTrue($saved->edited);
        self::assertNotSame(self::SUBJECT, $saved->default->subject, 'the plugin\'s stays to go back to');
        $this->ship($order);
        self::assertSame("ada@example.com: Order {$order->number} left the workshop", $this->lastMail());
        $html = $this->shop->mail->emails[\count($this->shop->mail->emails) - 1]->html;
        self::assertStringContainsString('On its way, Ada', $html);
        self::assertStringContainsString('E-book', $html);

        self::assertFalse($this->editor->reset('order-shipped')->edited);
        $this->shop->emails->send($order->number, EmailKind::OrderShipped);
        self::assertSame("ada@example.com: [Lamp Shop] Your order #{$order->number} is on its way", $this->lastMail());
    }

    public function testEachReadsItInTheirLanguageAndWhatTheShopDidNotTranslateAsThePluginHasIt(): void
    {
        $this->speaksGerman();
        $this->shop->words['de_DE'] = ['See your order online' => 'Ihre Bestellung ansehen'];
        $pieces = [...self::PIECES, ['type' => 'button', 'text' => 'See your order online', 'to' => 'order', 'link' => true], ['type' => 'text', 'text' => 'Bye']];
        $saved = $this->editor->save('order-shipped', new SaveEmail(self::SUBJECT, $pieces, [
            new EmailWords(self::SUBJECT, 'de_DE', 'Bestellung {order_number} ist unterwegs'),
            new EmailWords('On its way, {first_name}', 'de_DE', 'Unterwegs, <em>{first_name}</em><script>x</script>'),
            new EmailWords('No text of it', 'de_DE', 'Nichts'),
        ]), 7);
        self::assertEquals([new EmailWords(self::SUBJECT, 'de_DE', 'Bestellung {order_number} ist unterwegs'), new EmailWords('On its way, {first_name}', 'de_DE', 'Unterwegs, <em>{first_name}</em>')], $saved->translations, 'kept as the site\'s own words are: cleaned');
        $id = EmailTranslations::id('order-shipped');
        self::assertSame('Unterwegs, <em>{first_name}</em>', $this->shop->contentTranslations->of(EmailTranslations::TYPE, [$id])[$id][EmailTranslations::field('On its way, {first_name}')]['de_DE'] ?? null, 'and saved so');
        self::assertContainsEquals(new EmailWords('See your order online', 'de_DE', 'Ihre Bestellung ansehen'), $saved->provided);

        $english = $this->place();
        $this->shop->languages->locale = 'de_DE';
        $deutsch = $this->place();
        $this->shop->languages->locale = 'en_US';
        $this->ship($english);
        self::assertSame("ada@example.com: Order {$english->number} left the workshop", $this->lastMail());
        $this->ship($deutsch);
        self::assertSame("ada@example.com: Bestellung {$deutsch->number} ist unterwegs", $this->lastMail(), 'the order\'s language, whoever sends it');
        $html = $this->shop->mail->emails[\count($this->shop->mail->emails) - 1]->html;
        self::assertStringContainsString('Unterwegs, <em>Ada</em></h1>', $html, 'cleaned as every text is');
        self::assertStringContainsString('Ihre Bestellung ansehen', $html, 'the plugin\'s own words, in its translation');
        self::assertStringContainsString('Bye', $html, 'translated by no one: as it is');

        // Words changed are a new text: the old translation goes with the old words.
        $changed = $this->editor->save('order-shipped', new SaveEmail('It left', self::PIECES), 7);
        self::assertSame(['On its way, {first_name}'], array_map(static fn(EmailWords $words): string => $words->text, $changed->translations));
        self::assertCount(1, $this->shop->contentTranslations->of(EmailTranslations::TYPE, [EmailTranslations::id('order-shipped')])[EmailTranslations::id('order-shipped')] ?? []);
        $this->editor->reset('order-shipped');
        self::assertSame([], $this->shop->contentTranslations->of(EmailTranslations::TYPE, [EmailTranslations::id('order-shipped')]));
    }

    public function testAPreviewShowsAnEditWithItsTranslationsBeforeItIsSaved(): void
    {
        $this->speaksGerman();
        $order = $this->place();

        $preview = $this->editor->preview('order-shipped', new PreviewEmail(self::SUBJECT, self::PIECES));
        self::assertSame(["Order {$order->number} left the workshop", 'ada@example.com', $order->number], [$preview->subject, $preview->to, $preview->order]);
        self::assertStringContainsString('On its way, Ada', $preview->text);
        $german = $this->editor->preview('order-shipped', new PreviewEmail(self::SUBJECT, self::PIECES, [new EmailWords(self::SUBJECT, 'de_DE', 'Unterwegs')], locale: 'de_DE'));
        self::assertSame('Unterwegs', $german->subject);
        $look = $this->editor->preview('account-welcome', new PreviewEmail(look: new UpdateEmailLook(logo: 5, accent: '#ffee00', foot: 'From <a href="https://shop.test/">{site_name}</a>')))->html;
        self::assertStringContainsString('src="https://shop.test/pictures/5.png" width="180" alt="Lamp Shop"', $look);
        self::assertStringContainsString('bgcolor="#ffee00"', $look);
        self::assertStringContainsString('color:#000000;font-weight:600', $look, 'dark words on a light button');
        self::assertStringContainsString('From <a style="color:#ffee00;" href="https://shop.test/">Lamp Shop</a>', $look);
        self::assertFalse($this->editor->email('order-shipped')->edited, 'not saved');

        $this->expectExceptionMessage('The site has no fr_FR to write emails in.');
        $this->editor->preview('order-shipped', new PreviewEmail(locale: 'fr_FR'));
    }

    public function testWhatAnEmailCannotBeWithoutIsPutBack(): void
    {
        $this->place();

        $empty = [['type' => 'text', 'text' => 'Hi']];
        self::assertStringContainsString('ABCD-EFGH-JKLM-NPQR', $this->editor->preview('gift-card', new PreviewEmail('A card', $empty))->html);
        self::assertStringContainsString('>Choose your password</a>', $this->editor->preview('account-confirm', new PreviewEmail('Account', $empty))->html);
        self::assertStringContainsString('A note from the shop to the customer.', $this->editor->preview('customer-note', new PreviewEmail('Note', $empty))->html);
        self::assertStringContainsString('E-book', $this->editor->preview('order-received', new PreviewEmail('Order', $empty))->html);
        self::assertStringNotContainsString('E-book', $this->editor->preview('order-shipped', new PreviewEmail('Order', $empty))->html, 'what the shop may leave out stays out');
    }

    public function testDeletingThePictureThatLedToPaymentBringsBackThePayButton(): void
    {
        $picture = ['type' => 'picture', 'image' => 5, 'alt' => 'Try again', 'to' => 'pay'];
        $this->editor->save('order-failed', new SaveEmail('Payment', [
            ['type' => 'columns', 'columns' => [[['type' => 'text', 'text' => 'Try again']], [$picture]]],
        ]), 7);
        $write = fn(): Email => $this->shop->writer->write('order-failed', 'ada@example.com', null, ['receipt_url' => 'https://shop.test/receipt']);
        $link = 'https://shop.test/receipt#pay';
        $before = $write();
        self::assertSame(1, substr_count($before->html, $link));
        self::assertStringNotContainsString('Pay now', $before->html);

        $this->shop->site->pictures = [];
        $after = $write();
        self::assertSame(1, substr_count($after->html, $link));
        self::assertStringContainsString('>Pay now</a>', $after->html);
        self::assertStringContainsString($link, $after->text);
    }

    public function testAConfirmationButtonWithNothingToSayStillLeavesTheLinkInTheReadersLanguage(): void
    {
        $this->speaksGerman();
        $this->shop->words['de_DE'] = ['Choose your password' => 'Passwort wählen'];
        $this->editor->save('account-confirm', new SaveEmail('Account', [
            ['type' => 'button', 'text' => '{guest_orders}', 'to' => 'link'],
        ]), 7);
        $link = 'https://shop.test/confirm';
        $email = $this->shop->writer->write('account-confirm', 'ada@example.com', 'de_DE', ['link' => $link, 'guest_orders' => false]);

        self::assertStringContainsString('>Passwort wählen</a>', $email->html);
        self::assertSame(1, substr_count($email->html, $link));
        self::assertStringContainsString($link, $email->text);
    }

    public function testOneWorkingLinkIsEnoughWhenAnotherPictureIsGone(): void
    {
        $this->editor->save('account-confirm', new SaveEmail('Account', [
            ['type' => 'picture', 'image' => 6, 'to' => 'link'],
            ['type' => 'button', 'text' => 'Continue', 'to' => 'link', 'link' => true],
        ]), 7);
        $link = 'https://shop.test/confirm';
        $email = $this->shop->writer->write('account-confirm', 'ada@example.com', null, ['link' => $link]);

        self::assertStringContainsString('>Continue</a>', $email->html);
        self::assertSame(1, substr_count($email->html, $link));
    }

    public function testThePreviewRestoresOnlyTheMissingDestinationWhenTwoAreRequired(): void
    {
        $preview = $this->editor->preview('account-exists', new PreviewEmail('Account', [
            ['type' => 'button', 'text' => 'Sign in', 'to' => 'login'],
            ['type' => 'picture', 'image' => 6, 'to' => 'password'],
        ]));

        self::assertStringContainsString('>Sign in</a>', $preview->html);
        self::assertStringNotContainsString('>Log in</a>', $preview->html);
        self::assertSame(1, substr_count($preview->html, '>Set a new password</a>'));
    }

    public function testWhatExtensionsKeepOnTheOrderIsAValueOfItsEmails(): void
    {
        $order = $this->place();
        $this->shop->extensions->stores[] = new StoreDeclaration('courier', 'courier/courier.php', 'Courier', [
            new RecordField(ShopRecord::Order, 'note', Kind::Text, 'Courier\'s note', themes: true),
            new RecordField(ShopRecord::Order, 'fragile', Kind::Bool, 'Fragile', themes: true),
            new RecordField(ShopRecord::Order, 'secret', Kind::Text, 'Not for customers'),
            new RecordField(ShopRecord::Order, 'route', Kind::Map, 'Route', themes: true),
        ]);
        $this->shop->recordFields->shop = ['order' => [$order->number]];
        foreach (['note' => 'Ring <twice>', 'fragile' => true] as $field => $value) {
            $this->shop->transactions->run(fn() => $this->shop->recordFields->setField(RecordOwner::plugin('courier'), 'order', $order->number, $field, $value));
        }

        $offered = array_values(array_filter($this->editor->email('order-shipped')->values, static fn(EmailValueView $value): bool => $value->extension !== null));
        self::assertEquals([new EmailValueView('order.courier.note', 'Courier\'s note', 'Courier'), new EmailValueView('order.courier.fragile', 'Fragile', 'Courier')], $offered);
        $pieces = [['type' => 'text', 'text' => 'They say: {order.courier.note}'], ['type' => 'text', 'text' => 'Fragile: {order.courier.fragile}'], ['type' => 'text', 'text' => 'Gone: {order.gone.away}'], ['type' => 'text', 'text' => 'Hidden: {order.courier.secret}']];
        $html = $this->editor->preview('order-shipped', new PreviewEmail('Sent {order.courier.note}', $pieces))->html;

        self::assertStringContainsString('They say: Ring &lt;twice&gt;</p>', $html);
        self::assertStringContainsString('Fragile: Yes</p>', $html);
        self::assertStringNotContainsString('Gone', $html, 'an extension the shop has no more says nothing');
        self::assertStringNotContainsString('Hidden', $html, 'nor a field it keeps to itself');
    }

    public function testTheTranslationServiceGetsTheTextsOfWhatTheShopWrote(): void
    {
        $this->editor->save('order-shipped', new SaveEmail(self::SUBJECT, self::PIECES), 7);
        $packages = new EmailPackages($this->shop->editedEmails, $this->shop->editableEmails);

        $id = EmailTranslations::id('order-shipped');
        self::assertSame([$id], [...$packages->ids()]);
        self::assertSame([self::SUBJECT, 'On its way, {first_name}', 'See it'], array_map(static fn($string): string => $string->value, $packages->package($id)->strings ?? []));
        self::assertNull($packages->package(EmailTranslations::id('order-received')), 'the plugin\'s own are translated with it');
    }

    public function testAnExtensionsOwnEmailIsLaidOutBesideTheShops(): void
    {
        $email = self::createStub(OwnEmail::class);
        $email->method('id')->willReturn('loyalty_birthday');
        $email->method('title')->willReturn('Birthday wishes');
        $email->method('addOn')->willReturn('Loyalty');
        $email->method('values')->willReturn(['first_name' => 'First name', 'code' => 'Coupon code']);
        $email->method('places')->willReturn(['gift' => 'The gift']);
        $email->method('samples')->willReturn(['first_name' => 'Ada']);
        $email->method('subject')->willReturn('Happy birthday, {first_name}');
        $email->method('pieces')->willReturn([['type' => 'text', 'text' => 'Your code: {code}'], ['type' => 'button', 'text' => 'Open it', 'to' => 'gift']]);
        $broken = self::createStub(OwnEmail::class);
        $broken->method('id')->willReturn('loyalty_broken');
        $broken->method('values')->willReturn(['Not a name' => 'x']);
        $this->shop->extensions->ownEmails = [$broken, $email];
        $name = 'add-on-loyalty_birthday';

        $listed = $this->editor->all();
        self::assertCount(38, $listed, 'one that breaks a rule is left out, and the others stand');
        self::assertEquals(new EmailItemView($name, 'extension', false, null, 'Birthday wishes', 'Loyalty'), end($listed));
        $content = $this->editor->email($name);
        self::assertSame('Birthday wishes', $content->title);
        self::assertSame(['site_name', 'first_name', 'code'], array_column($content->values, 'name'));
        self::assertSame(['shop', 'gift'], array_column($content->places, 'name'));
        $preview = $this->editor->preview($name, new PreviewEmail());
        self::assertSame('Happy birthday, Ada', $preview->subject);
        self::assertStringContainsString('Your code: Coupon code', $preview->html, 'a value without a sample says its label');

        $this->editor->save($name, new SaveEmail('For {first_name}', [['type' => 'text', 'text' => '{code}']]), 7);
        self::assertSame('For Ada', $this->editor->preview($name, new PreviewEmail())->subject);
        self::assertNotNull(new EmailPackages($this->shop->editedEmails, $this->shop->editableEmails)->package(EmailTranslations::id($name)));

        $this->shop->extensions->ownEmails = [];
        self::assertNull(new EmailPackages($this->shop->editedEmails, $this->shop->editableEmails)->package(EmailTranslations::id($name)));
        $this->expectException(EmailNotFound::class);
        $this->editor->email($name);
    }

    public function testAnExtensionsPartStandsWhereTheShopPutsItWithTheNumberOfTheOrder(): void
    {
        $order = $this->place();
        $part = self::createStub(EmailPart::class);
        $part->method('id')->willReturn('loyalty_points');
        $part->method('title')->willReturn('Points');
        $part->method('addOn')->willReturn('Loyalty');
        $part->method('about')->willReturn([ShopRecord::Order]);
        $part->method('pieces')->willReturnCallback(static fn(ShownEmail $email): array => [['type' => 'text', 'text' => "Order {$email->order} earned 12 points"]]);
        $this->shop->extensions->emailParts = [$part];
        $pieces = [['type' => 'text', 'text' => 'Before'], ['type' => 'part', 'part' => 'add-on-loyalty_points'], ['type' => 'text', 'text' => 'After']];

        $saved = $this->editor->save('order-shipped', new SaveEmail('Sent', $pieces), 7);
        self::assertContainsEquals(new EmailPartView('add-on-loyalty_points', 'Points', '', 'Loyalty'), $saved->parts);
        self::assertMatchesRegularExpression("/Before.*Order {$order->number} earned 12 points.*After/s", $this->editor->preview('order-shipped', new PreviewEmail())->html);
        self::assertArrayHasKey('add-on-loyalty_points', $this->editor->preview('order-completed', new PreviewEmail())->parts, 'drawn for the editor to show, once it is added');

        $this->shop->extensions->emailParts = [];
        self::assertMatchesRegularExpression('/Before.*After/s', $this->editor->preview('order-shipped', new PreviewEmail())->html);
        $this->editor->save('order-shipped', new SaveEmail('Sent', $pieces), 7);
    }

    public function testAnOrdersItemsShowTheFieldsOfTheirProductsTheShopPicks(): void
    {
        $order = $this->place();
        $product = $this->shop->orders->order($order->number)->lines[0]->productId;
        $this->shop->extensions->stores[] = new StoreDeclaration('courier', 'courier/courier.php', 'Courier', [
            new RecordField(ShopRecord::Product, 'care', Kind::Text, 'Care', themes: true),
            new RecordField(ShopRecord::Product, 'origin', Kind::Text, 'Made in', themes: true),
            new RecordField(ShopRecord::Product, 'cost', Kind::Text, 'What we paid'),
        ]);
        $this->shop->recordFields->shop = ['product' => [$product]];
        foreach (['care' => 'Wash <cold>', 'origin' => 'Plovdiv', 'cost' => '2.00'] as $field => $value) {
            $this->shop->transactions->run(fn() => $this->shop->recordFields->setField(RecordOwner::plugin('courier'), 'product', $product, $field, $value));
        }
        $service = new EmailSettingsService($this->shop->emailSettings, $this->shop->site, $this->shop->emailFields);
        self::assertStringNotContainsString('Care', $this->editor->preview('order-shipped', new PreviewEmail())->html, 'none until the shop picks it');

        $saved = $service->update(new UpdateEmailSettings(itemFields: ['product.courier.care', 'product.courier.care', 'product.courier.cost', 'product.gone.away']));
        $html = $this->editor->preview('order-shipped', new PreviewEmail())->html;

        self::assertSame(['product.courier.care', 'product.courier.origin'], array_column($saved->itemFieldsOffered, 'name'));
        self::assertSame(['product.courier.care', 'product.courier.cost', 'product.gone.away'], $saved->itemFields);
        self::assertStringContainsString('Care: Wash &lt;cold&gt;</small>', $html);
        self::assertStringNotContainsString('Plovdiv', $html, 'one not picked');
        self::assertStringNotContainsString('What we paid', $html, 'one the extension keeps to itself never shows');

        $this->expectException(RuleViolation::class);
        $service->update(new UpdateEmailSettings(itemFields: ['order.courier.note']));
    }

    public function testATranslationIsKeptAlsoWhereItsTextWasWrittenAnew(): void
    {
        $this->speaksGerman();
        $typed = '<b>Hello</b> you';
        $saved = $this->editor->save('account-welcome', new SaveEmail('Hi & bye', [['type' => 'text', 'text' => $typed]], [new EmailWords($typed, 'de_DE', 'Hallo du'), new EmailWords('Hi & bye', 'de_DE', 'Hallo')]), 7);

        self::assertEqualsCanonicalizing([['<strong>Hello</strong> you', 'Hallo du'], ['Hi & bye', 'Hallo']], array_map(static fn(EmailWords $words): array => [$words->text, $words->words], $saved->translations));
    }

    public function testWordsOfAnotherLanguageAreReadAsTheEmailKeepsItsOwnWhoeverWroteThem(): void
    {
        $this->speaksGerman();
        $pieces = [['type' => 'text', 'text' => 'Hello'], ['type' => 'button', 'text' => 'Pay <now>', 'to' => 'order', 'link' => true]];
        $this->editor->save('order-shipped', new SaveEmail('Hi', $pieces, [new EmailWords('Pay <now>', 'de_DE', 'Jetzt <zahlen>')]), 7);
        $id = EmailTranslations::id('order-shipped');
        // Written past the editor, as a translation plugin writes them.
        $this->shop->transactions->run(fn() => $this->shop->contentTranslations->write(EmailTranslations::TYPE, $id, [
            EmailTranslations::field('Hello') => ['de_DE' => 'Hallo <iframe srcdoc="x"></iframe><a href="javascript:x()" onclick="x()">du</a>'],
            EmailTranslations::field('Pay <now>') => ['de_DE' => 'Jetzt <zahlen>'],
        ]));

        $read = [];
        foreach ($this->editor->email('order-shipped')->translations as $words) {
            $read[$words->text] = $words->words;
        }
        self::assertSame('Jetzt <zahlen>', $read['Pay <now>'] ?? null, 'a button\'s words are plain: as they came, written out where they are shown');
        self::assertArrayHasKey('Hello', $read);
        self::assertStringStartsWith('Hallo', $read['Hello']);
        foreach (['<iframe', 'srcdoc', 'javascript:', 'onclick'] as $not) {
            self::assertStringNotContainsString($not, $read['Hello'], 'a paragraph\'s are cleaned as its own are');
        }
    }

    /** @param list<array<string, mixed>> $pieces */
    #[DataProvider('refused')]
    public function testWhatThisEmailDoesNotHaveIsRefused(array $pieces, string $says): void
    {
        $this->expectException(EmailRuleViolation::class);
        $this->expectExceptionMessage($says);
        $this->editor->save('account-welcome', new SaveEmail('Hello', $pieces), 7);
    }

    /** @return iterable<string, array{list<array<string, mixed>>, string}> */
    public static function refused(): iterable
    {
        yield 'another email\'s value' => [[['type' => 'text', 'text' => 'Order {order_number}']], 'This email has no value {order_number}.'];
        yield 'a field of a record it is not about' => [[['type' => 'text', 'text' => '{order.courier.note}']], 'This email has no value {order.courier.note}.'];
        yield 'another email\'s place' => [[['type' => 'button', 'text' => 'Pay', 'to' => 'pay']], 'No button of this email can go to "pay".'];
        yield 'another email\'s part' => [[['type' => 'part', 'part' => 'order-items']], 'This email has no part "order-items".'];
    }

    public function testOrderEmailsNeedAnOrderToShowWith(): void
    {
        try {
            $this->editor->preview('order-shipped', new PreviewEmail());
            self::fail('no order');
        } catch (EmailRuleViolation $e) {
            self::assertSame('orillacart_no_order_to_preview', $e->errorCode);
        }
        foreach (['wp-config', 'extension'] as $name) {
            try {
                $this->editor->email($name);
                self::fail('not an email the shop writes');
            } catch (EmailNotFound) {
            }
        }
    }

    private function speaksGerman(): void
    {
        $this->shop->contentLanguages->languages = [new Language('en', 'en_US', 'English'), new Language('de', 'de_DE', 'Deutsch')];
    }

    public function testATestGoesToWhoeverAsks(): void
    {
        $this->place();

        $sent = $this->editor->sendTest('order-received', new PreviewEmail(), 7);

        self::assertTrue($sent->sent);
        self::assertSame('manager@shop.test', $sent->to);
        self::assertStringStartsWith('manager@shop.test: Test: [Lamp Shop] We received your order', $this->lastMail());
    }

    public function testOrderEmailsAreForThoseWhoMayLookAtOrders(): void
    {
        $order = $this->place();
        $this->authorization->capabilities = [Capability::SETTINGS];
        $mails = \count($this->shop->mail->emails);

        foreach ([fn(): object => $this->editor->preview('order-received', new PreviewEmail(order: $order->number)), fn(): object => $this->editor->sendTest('order-received', new PreviewEmail(order: $order->number), 7), fn(): object => $this->editor->preview('refund-made', new PreviewEmail())] as $asked) {
            try {
                $asked();
                self::fail('the editor\'s right is not the orders\' right');
            } catch (EmailRuleViolation $e) {
                self::assertSame('orillacart_order_email_right', $e->errorCode);
            }
        }
        self::assertCount($mails, $this->shop->mail->emails, 'no order went out by mail either');
        self::assertNull($this->editor->preview('account-welcome', new PreviewEmail())->order, 'an email of no order still shows');

        $this->authorization->capabilities[] = Capability::VIEW_ORDERS;
        self::assertSame($order->number, $this->editor->preview('order-received', new PreviewEmail(order: $order->number))->order, 'the preview names the order it shows, for the answer to need the orders\' right');
    }

    private function place(): PlacedOrderView
    {
        $owner = new CartOwner($this->shop->cartAdding->add(new CartOwner(null), new AddToCart(20))->newToken);

        return $this->shop->placement->placeOrder($owner, new PlaceOrder('ada@example.com', new AddressData('Ada', 'Lovelace', '1 Vitosha Blvd', 'Sofia', '1000', 'BG', '+359 2 000 0000'), payment: 'bank_transfer'));
    }

    private function ship(PlacedOrderView $order): void
    {
        $this->shop->orderPayments->markPaid($order->number, null);
        $this->shop->orders->changeStatus($order->number, new ChangeOrderStatus('shipped'), 1);
    }

    private function lastMail(): string
    {
        $mails = $this->shop->mail->summary();

        return $mails === [] ? '' : $mails[\count($mails) - 1];
    }
}
