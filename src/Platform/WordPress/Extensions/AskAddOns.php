<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Extensions;

use OrillaCart\Catalog\Domain\Event\ProductDeleting;
use OrillaCart\Extension\Event\Question;
use OrillaCart\Ordering\Domain\Event\OrderCancelling;
use OrillaCart\Ordering\Domain\Event\OrderDeleting;
use OrillaCart\Ordering\Domain\Event\OrderPlacing;
use OrillaCart\Returns\Application\Dto\ReturnView;
use OrillaCart\Returns\Application\Returns;
use OrillaCart\Returns\Domain\ReturnReason;
use OrillaCart\Returns\Domain\ReturnStatus;
use OrillaCart\Shared\Domain\RuleViolation;
use OrillaCart\Shared\Security\LoggedText;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * Asks the add-ons before a change they may refuse (Extension\Event\Question, design 84), inside its transaction and
 * after the shop's own areas had their say. The first no ends it. An add-on that fails to answer counts as a no: what it
 * would have kept cannot be brought back.
 */
final readonly class AskAddOns
{
    /** After the areas' own listeners. */
    private const int LAST = -100;
    private const int LONGEST = 300;
    /** The add-on's words go in as a value: never looked up as the shop's, nor read as a format. */
    private const string ITS_WORDS = '%s';

    public function __construct(
        private WordPressExtensions $extensions,
        private Returns $returns,
        private LoggerInterface $logger,
    ) {}

    #[AsEventListener(priority: self::LAST)]
    public function placingOrder(OrderPlacing $event): void
    {
        $this->ask(Question::PlaceOrder, $event->orderId);
    }

    #[AsEventListener(priority: self::LAST)]
    public function deletingOrder(OrderDeleting $event): void
    {
        // Test data is cleaned up whatever an add-on thinks of it (design 62).
        if (!$event->test) {
            $this->ask(Question::DeleteOrder, $event->orderId);
        }
    }

    #[AsEventListener(priority: self::LAST)]
    public function cancellingOrder(OrderCancelling $event): void
    {
        if ($this->extensions->asked(Question::CancelOrder) !== [] && !$this->withdrawn($event->orderId)) {
            $this->ask(Question::CancelOrder, $event->orderId);
        }
    }

    #[AsEventListener(priority: self::LAST)]
    public function deletingProduct(ProductDeleting $event): void
    {
        $this->ask(Question::DeleteProduct, $event->productId);
    }

    /** @throws RuleViolation with the first add-on's reason */
    private function ask(Question $question, int $id): void
    {
        foreach ($this->extensions->asked($question) as $method) {
            try {
                $reason = $method->call([$id]);
            } catch (\Throwable $e) {
                $this->logger->error('A plugin could not answer {question} for {id} ({callback}), so it was refused: {message}', ['question' => $question->value, 'id' => $id, 'callback' => $method->name(), 'message' => $e->getMessage(), 'exception' => $e]);

                if ($question === Question::PlaceOrder) {
                    // Read by the customer: which plugin it was is for the shop, in its log.
                    throw new RuleViolation('The order could not be placed just now, and nothing was charged. Try again in a moment.', 'orillacart_plugin_no_answer', $e);
                }

                throw new RuleViolation('Nothing was changed: a plugin (%s) has a say in this and could not answer. Shop → Status → Problems tells what went wrong. If it goes on, ask the plugin\'s author, or switch the plugin off.', 'orillacart_plugin_no_answer', $e, [self::plain($method->name())]);
            }
            if ($reason === null) {
                continue;
            }
            $words = \is_string($reason) ? self::plain($reason) : '';

            throw $words === ''
                ? new RuleViolation('Nothing was changed: a plugin (%s) refused it without saying why.', 'orillacart_plugin_refused', values: [self::plain($method->name())])
                : new RuleViolation(self::ITS_WORDS, 'orillacart_plugin_refused', values: [$words]);
        }
    }

    /** The customer withdrew from the purchase, as the law lets them: no add-on may keep the order open. */
    private function withdrawn(int $orderId): bool
    {
        return array_any(
            $this->returns->forOrder($orderId)->returns,
            static fn(ReturnView $return): bool => $return->reason === ReturnReason::Withdrawal->value && $return->status !== ReturnStatus::Refused->value,
        );
    }

    private static function plain(string $text): string
    {
        return mb_substr(trim(LoggedText::oneLine(mb_scrub($text, 'UTF-8'))), 0, self::LONGEST, 'UTF-8');
    }
}
