<?php

declare(strict_types=1);

namespace OrillaCart\Integrations\Infrastructure\WordPress;

use OrillaCart\Integrations\Application\WebhookTopics;
use OrillaCart\Shared\Extension\InstalledExtensions;

/**
 * The shop's webhook topics, the events add-ons declare for webhooks, and topics they add on the filter orillacart_webhook_topics (topic => label); an
 * add-on then sends its events with do_action('orillacart_send_webhook', $topic, $data).
 */
final readonly class WordPressWebhookTopics implements WebhookTopics
{
    public function __construct(private InstalledExtensions $extensions) {}

    public function all(): array
    {
        $topics = [
            self::ORDER_PLACED => __('Order placed', 'orillacart'),
            self::ORDER_PAID => __('Order paid', 'orillacart'),
            self::ORDER_STATUS_CHANGED => __('Order status changed', 'orillacart'),
            self::ORDER_REFUNDED => __('Order refunded', 'orillacart'),
            self::ORDER_DELETED => __('Order deleted', 'orillacart'),
            self::PRODUCT_CHANGED => __('Product changed', 'orillacart'),
            self::STOCK_CHANGED => __('Stock changed', 'orillacart'),
        ];
        foreach ($this->extensions->addOnEvents() as $event) {
            if ($event->webhook) {
                $topics[self::ADD_ON . $event->name] = $event->says;
            }
        }
        $added = apply_filters('orillacart_webhook_topics', []);
        foreach (\is_array($added) ? $added : [] as $topic => $label) {
            if (\is_string($topic) && preg_match('/^[a-z0-9_]+\.[a-z0-9_.]+$/D', $topic) === 1 && !isset($topics[$topic]) && $topic !== self::PING && !str_starts_with($topic, self::ADD_ON) && \is_string($label)) {
                $topics[$topic] = $label;
            }
        }

        return $topics;
    }
}
