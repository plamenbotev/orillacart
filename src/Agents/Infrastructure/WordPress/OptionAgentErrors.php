<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Infrastructure\WordPress;

use OrillaCart\Agents\Application\AgentErrors;
use OrillaCart\Shared\Lifecycle\LifecycleListener;
use OrillaCart\Shared\Lifecycle\RemovesShopData;

/**
 * The last errors agents met, in an option of their own, not autoloaded. The same error of the same platform at
 * the same operation is written once in ten minutes, so an agent that repeats itself neither fills the list nor
 * makes the shop write for each try.
 */
final readonly class OptionAgentErrors implements AgentErrors, LifecycleListener, RemovesShopData
{
    public const string OPTION = 'orillacart_agent_errors';
    private const int AGAIN_AFTER = 600;

    public function met(string $platform, string $operation, string $code, string $text, \DateTimeImmutable $at): void
    {
        $kept = $this->last();
        foreach ($kept as $error) {
            if ([$error['platform'], $error['operation'], $error['code']] === [$platform, $operation, $code] && strtotime($error['at']) > $at->getTimestamp() - self::AGAIN_AFTER) {
                return;
            }
        }
        array_unshift($kept, ['at' => $at->format(\DATE_ATOM), 'platform' => mb_substr($platform, 0, 100), 'operation' => mb_substr($operation, 0, 40), 'code' => mb_substr($code, 0, 60), 'text' => mb_substr($text, 0, 300)]);
        update_option(self::OPTION, \array_slice($kept, 0, self::KEPT), false);
    }

    public function last(): array
    {
        $kept = get_option(self::OPTION, []);
        $errors = [];
        foreach (\is_array($kept) ? $kept : [] as $error) {
            if (\is_array($error) && \is_string($error['at'] ?? null) && \is_string($error['platform'] ?? null) && \is_string($error['operation'] ?? null) && \is_string($error['code'] ?? null) && \is_string($error['text'] ?? null)) {
                $errors[] = ['at' => $error['at'], 'platform' => $error['platform'], 'operation' => $error['operation'], 'code' => $error['code'], 'text' => $error['text']];
            }
        }

        return \array_slice($errors, 0, self::KEPT);
    }

    public function activate(): void {}

    public function upgrade(?string $fromVersion): void {}

    public function deactivate(): void {}

    public function uninstall(): void
    {
        delete_option(self::OPTION);
    }
}
