<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress;

/** Another plugin's callback on one of the shop's actions, run by the guard given (HookCallbacks). */
final readonly class GuardedCallback
{
    /**
     * @param callable $callback as WordPress keeps it: a function's name, an object or class with its method, or a closure
     * @param \Closure(\Closure(): void, mixed, list<mixed>): void $guard
     */
    public function __construct(
        public mixed $callback,
        private \Closure $guard,
    ) {}

    public function __invoke(mixed ...$arguments): void
    {
        $callback = $this->callback;
        ($this->guard)(static function () use ($callback, $arguments): void {
            if (!\is_callable($callback)) {
                throw new \LogicException('It can no longer be called.');
            }
            $callback(...$arguments);
        }, $callback, array_values($arguments));
    }
}
