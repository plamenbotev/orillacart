<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Extensions;

use OrillaCart\Extension\Background\Jobs;
use OrillaCart\Jobs\Application\FailedJobs;
use OrillaCart\Jobs\Application\Jobs as ShopJobs;

/** The add-ons' work in the shop's queue: their jobs, their events' handlers in the background, their schedules. */
final readonly class AddOnJobs implements Jobs
{
    private const int MOST_BYTES = 131_072;
    private const int LONGEST_KEY = 100;

    public function __construct(
        private ShopJobs $jobs,
        private WordPressExtensions $extensions,
        private FailedJobs $failed,
    ) {}

    public static function callOf(string $job): string
    {
        return 'job:' . $job;
    }

    public function push(string $job, array $arguments = [], ?\DateTimeImmutable $at = null, ?string $key = null): void
    {
        if ($this->extensions->call(self::callOf($job)) === null) {
            throw new \LogicException(\sprintf('No add-on has the job "%s": give a public method #[Job(\'%s\')] and its class to Registry::add().', $job, $job));
        }
        $this->later(self::callOf($job), $arguments, $at, $key === null ? null : self::uniqueKey($job, $key), $this->extensions->job(self::callOf($job))->keepFailed ?? true);
    }

    public function cancel(string $job, string $key): bool
    {
        return $this->jobs->cancel(RunAddOnWork::TYPE, self::uniqueKey($job, $key));
    }

    public function forget(string $job, string $parameter, int|string $value): int
    {
        return $this->forgetWith($job, [$parameter => $value]);
    }

    public function forgetWith(string $job, array $given): int
    {
        $call = self::callOf($job);
        $parameters = $this->extensions->call($call)?->parameters() ?? throw new \LogicException(\sprintf('No add-on has the job "%s".', $job));
        $arguments = [];
        foreach ($given as $parameter => $value) {
            $at = array_search($parameter, $parameters, true);
            if ($at === false) {
                throw new \LogicException(\sprintf('The job "%s" takes no "%s".', $job, $parameter));
            }
            $arguments[$at] = $value;
        }
        $having = ['call' => $call, 'arguments' => $arguments];

        return $this->jobs->forgetWith(RunAddOnWork::TYPE, $having)
            + $this->failed->forgetWhere(RunAddOnWork::TYPE, static fn(array $payload): bool => array_replace_recursive($payload, $having) === $payload);
    }

    /**
     * Puts one of the add-ons' background calls in the queue.
     *
     * @param list<mixed> $arguments
     * @param bool $keepFailed whether it stays among the failed jobs (Background\Job::$keepFailed)
     */
    public function later(string $call, array $arguments, ?\DateTimeImmutable $at = null, ?string $uniqueKey = null, bool $keepFailed = true): void
    {
        if (!self::plain($arguments) || \strlen(json_encode($arguments, \JSON_THROW_ON_ERROR)) > self::MOST_BYTES) {
            throw new \LogicException(\sprintf('What "%s" is given for later must be numbers, texts, true or false, null and lists of them, at most %d bytes as JSON: give ids and look the rest up when it runs.', $call, self::MOST_BYTES));
        }
        // Said in the job itself: it holds true when the add-on is off by the time it fails.
        $this->jobs->push(RunAddOnWork::TYPE, ['call' => $call, 'arguments' => $arguments] + ($keepFailed ? [] : [RunAddOnWork::DROPPED => true]), $uniqueKey, $at);
    }

    private static function uniqueKey(string $job, string $key): string
    {
        if ($key === '' || mb_strlen($key) > self::LONGEST_KEY) {
            throw new \LogicException(\sprintf('A job\'s key is 1 to %d characters.', self::LONGEST_KEY));
        }

        return self::callOf($job) . ':' . $key;
    }

    /**
     * Whether these are numbers, texts, true or false, null and lists of them: what add-ons may hand on.
     *
     * @param array<mixed> $values
     */
    public static function plain(array $values): bool
    {
        return array_all($values, static fn(mixed $value): bool => $value === null || \is_scalar($value) || \is_array($value) && self::plain($value));
    }
}
