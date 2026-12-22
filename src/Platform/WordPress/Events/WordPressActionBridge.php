<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Events;

use OrillaCart\Platform\Doctrine\AfterCommit;
use OrillaCart\Platform\WordPress\HookCallbacks;
use OrillaCart\Shared\Domain\Event\PublicEvent;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\EventDispatcher\StoppableEventInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\DependencyInjection\Attribute\AutowireDecorated;

/**
 * Announces public domain events to WordPress as "orillacart_*" actions, after the plugin's own
 * listeners ran and once the transaction they happened in committed, so an add-on never acts on an order the
 * database then rolls back. This is the one place domain events leave the plugin. A plugin whose handler throws is
 * logged: the others still hear of it, and the shop's work goes on (design 84).
 */
#[AsDecorator('event_dispatcher')]
final readonly class WordPressActionBridge implements EventDispatcherInterface
{
    public const string PREFIX = 'orillacart_';

    public function __construct(
        #[AutowireDecorated]
        private EventDispatcherInterface $inner,
        private AfterCommit $afterCommit,
        private LoggerInterface $logger,
    ) {}

    public function dispatch(object $event): object
    {
        $event = $this->inner->dispatch($event);

        $stopped = $event instanceof StoppableEventInterface && $event->isPropagationStopped();
        if ($event instanceof PublicEvent && !$stopped) {
            $hook = self::PREFIX . $event->hookName();
            $arguments = $event->hookArguments();
            $this->afterCommit->defer(function () use ($hook, $arguments): void {
                HookCallbacks::guard($hook, $this->heard($hook));
                do_action($hook, ...$arguments);
            });
        }

        return $event;
    }

    /** @return \Closure(\Closure(): void, mixed): void runs one plugin's handler of the action */
    private function heard(string $hook): \Closure
    {
        return function (\Closure $handle, mixed $callback) use ($hook): void {
            try {
                $handle();
            } catch (\Throwable $e) {
                $this->logger->error('A plugin failed when told of {action} ({callback}): {message}', ['action' => $hook, 'callback' => HookCallbacks::describe($callback), 'message' => $e->getMessage(), 'exception' => $e]);
            }
        };
    }
}
