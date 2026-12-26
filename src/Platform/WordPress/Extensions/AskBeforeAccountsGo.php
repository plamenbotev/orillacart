<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Extensions;

use OrillaCart\Records\Application\ObjectStore;
use OrillaCart\Shared\Domain\RuleViolation;
use OrillaCart\Shared\I18n\Translations;
use OrillaCart\Shared\Persistence\Transactions;
use OrillaCart\Shared\WordPress\AsHook;

/**
 * Before an account is deleted, whoever keeps something of its person forgets it: the shop what the add-ons' records name
 * as the customer's, each add-on the rest. One that cannot, as it is switched off or it failed, stops the deletion, and
 * whoever deletes reads why: with the account gone nobody could find what it left.
 *
 * On a network a site only lets go of its member, who keeps the account; deleting it asks every shop (Plugin).
 */
#[AsHook('delete_user')]
final readonly class AskBeforeAccountsGo
{
    public function __construct(private AddOnErasures $addOns, private ObjectStore $records, private Transactions $transactions, private Translations $translations) {}

    public function __invoke(int $id): void
    {
        if (!is_multisite()) {
            $this->forget($id);
        }
    }

    public function forget(int $id): void
    {
        $user = get_userdata($id);
        if ($user === false) {
            return;
        }
        try {
            $this->addOns->eraseFirst($user->user_email);
            $this->transactions->run(function () use ($id, $user): void {
                $this->records->forgetCustomer($id);
                $this->addOns->erasedPerson($user->user_email);
            });
        } catch (RuleViolation $e) {
            self::stop($this->translations->text($e->text));
        }
    }

    /** The shop of the site the process is on is behind the plugin's files and could not be brought up to them. */
    public static function couldNotAsk(): never
    {
        $name = get_option('blogname');
        /* translators: %s: the name of a site of the network. */
        self::stop(\sprintf(__('The shop of the site "%s" could not be updated, so what it keeps of this person could not be erased, and nothing was deleted. Open that site\'s admin, see that its update succeeds, and try again.', 'orillacart'), \is_string($name) ? $name : ''));
    }

    private static function stop(string $why): never
    {
        wp_die(esc_html($why), esc_html__('The account was not deleted', 'orillacart'), ['response' => 409, 'back_link' => true]);
    }
}
