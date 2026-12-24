<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Notifications\Infrastructure\WordPress\OptionEmailLookRepository;

/** The shop writes an email and chooses the look of them all in the admin: the editor's routes, and what is sent then. */
final class EmailsRestTest extends RestTestCase
{
    private const array WELCOME = ['subject' => 'Hello {first_name}', 'pieces' => [['type' => 'heading', 'text' => 'All set'], ['type' => 'button', 'text' => 'Your account', 'to' => 'account']]];

    protected function setUp(): void
    {
        parent::setUp();
        $this->clean();
    }

    protected function tearDown(): void
    {
        $this->clean();
        parent::tearDown();
    }

    public function testOnlyShopManagersEditEmails(): void
    {
        wp_set_current_user(0);
        self::assertSame(401, $this->request('GET', '/emails')->get_status());
        $this->actAs('subscriber');
        self::assertSame(403, $this->request('GET', '/emails')->get_status());
    }

    public function testTheShopSavesPreviewsTestsAndResetsAnEmail(): void
    {
        $user = $this->actAs('administrator');
        // WordPress tells the old address of a change, on a fresh site the first mail: not the one tested here.
        add_filter('send_email_change_email', '__return_false');
        wp_update_user(['ID' => $user, 'user_email' => 'owner@example.com']);
        remove_filter('send_email_change_email', '__return_false');

        $listed = array_column($this->rows($this->data($this->request('GET', '/emails'))), 'kind', 'name');
        self::assertSame('account_welcome', $listed['account-welcome'] ?? null);
        $email = $this->data($this->request('GET', '/emails/account-welcome'));
        self::assertFalse($email['edited']);
        self::assertSame($email['default'], $email['layout']);
        self::assertSame(404, $this->request('GET', '/emails/nothing')->get_status());

        $refused = $this->request('PUT', '/emails/account-welcome', ['subject' => 'Hello', 'pieces' => [['type' => 'html', 'html' => '<b>']]], nonce: true);
        self::assertSame([422, 'orillacart_email_piece'], [$refused->get_status(), $this->data($refused)['code']], (string) wp_json_encode($refused->get_data()));

        $preview = $this->request('POST', '/emails/account-welcome/preview', self::WELCOME + ['look' => ['accent' => '#aa0000']], nonce: true);
        self::assertSame(200, $preview->get_status(), (string) wp_json_encode($preview->get_data()));
        self::assertSame('Hello Ada', $this->data($preview)['subject']);
        $html = $this->data($preview)['html'];
        self::assertIsString($html);
        self::assertStringContainsString('background:#aa0000', $html);

        $saved = $this->request('PUT', '/emails/account-welcome', self::WELCOME, nonce: true);
        self::assertSame(200, $saved->get_status(), (string) wp_json_encode($saved->get_data()));
        self::assertTrue($this->data($saved)['edited']);
        $tested = $this->request('POST', '/emails/account-welcome/test', [], nonce: true);
        self::assertSame(['to' => 'owner@example.com', 'sent' => true], $this->data($tested));
        self::assertSame(['owner@example.com', 'Test: Hello Ada'], [$this->mails[0]['to'], $this->mails[0]['subject']]);

        $reset = $this->data($this->request('DELETE', '/emails/account-welcome', nonce: true));
        self::assertFalse($reset['edited']);
        self::assertSame($email['layout'], $reset['layout']);
    }

    public function testTheShopChangesTheLookOfItsEmails(): void
    {
        $this->actAs('administrator');
        $before = $this->data($this->request('GET', '/email-look'));
        self::assertNull($before['logo']);

        $refused = $this->request('PUT', '/email-look', ['accent' => 'red;}'], nonce: true);
        self::assertContains($refused->get_status(), [400, 422]);
        $saved = $this->request('PUT', '/email-look', ['accent' => '#AA0000', 'font' => 'georgia', 'foot' => 'Bye <script>x</script><b>{site_name}</b>'], nonce: true);
        self::assertSame(200, $saved->get_status(), (string) wp_json_encode($saved->get_data()));
        self::assertSame(['#aa0000', 'georgia', 'Bye <strong>{site_name}</strong>'], [$this->data($saved)['accent'], $this->data($saved)['font'], $this->data($saved)['foot']]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rows(mixed $value): array
    {
        self::assertIsArray($value);

        /** @var list<array<string, mixed>> */
        return array_values($value);
    }

    private function clean(): void
    {
        global $wpdb;
        self::assertInstanceOf(\wpdb::class, $wpdb);
        $wpdb->query("DELETE FROM {$wpdb->prefix}orillacart_edited_emails");
        delete_option(OptionEmailLookRepository::OPTION);
    }
}
