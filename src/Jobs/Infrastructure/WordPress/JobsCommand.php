<?php

declare(strict_types=1);

namespace OrillaCart\Jobs\Infrastructure\WordPress;

use OrillaCart\Jobs\Application\Dto\JobRun;
use OrillaCart\Jobs\Application\Dto\StartedJob;
use OrillaCart\Jobs\Application\FailedJobs;
use OrillaCart\Jobs\Application\JobHandlers;
use OrillaCart\Jobs\Application\JobQueue;
use OrillaCart\Jobs\Application\JobRunner;
use OrillaCart\Jobs\Application\Jobs;
use OrillaCart\Jobs\Application\JobSites;
use OrillaCart\Jobs\Application\JobWorkers;
use OrillaCart\Jobs\Application\SiteTurns;
use OrillaCart\Jobs\Application\WorkerMemory;
use OrillaCart\Jobs\Domain\JobKey;
use OrillaCart\Shared\Persistence\Doctrine\UtcDateTimeType;
use OrillaCart\Shared\WordPress\CliCommand;
use Psr\Clock\ClockInterface;

/**
 * Runs and inspects the shop's background jobs: search indexing, emails and the rest.
 */
final readonly class JobsCommand implements CliCommand
{
    public function __construct(
        private JobRunner $runner,
        private JobWorkers $workers,
        private JobHandlers $handlers,
        private JobQueue $queue,
        private FailedJobs $failed,
        private Jobs $jobs,
        private ClockInterface $clock,
        private JobSites $sites,
        private SiteTurns $turns,
    ) {}

    public static function name(): string
    {
        return 'orillacart jobs';
    }

    /**
     * Runs due jobs. With --loop it keeps running and waits for work, for a supervisor (Supervisor, systemd) to
     * keep alive: run several to do more at once; each takes different jobs. It stops cleanly on SIGTERM or
     * SIGINT, after `wp orillacart jobs restart`, or at a limit, and the supervisor starts a fresh one.
     *
     * ## OPTIONS
     *
     * [--loop]
     * : Keep running and wait for work.
     *
     * [--network]
     * : Serve every site of the network that runs the shop, a batch from each in turn, instead of the site --url
     * names: one cron line or one worker for the whole network. A site whose turn fails is left alone for a minute
     * and the others go on; one whose database is behind the update waits until it is brought up. The worker loads
     * the plugins of the site it starts as (--url, else the main site): a site with other plugins on is not served
     * and is named, for a worker of its own. Turn add-ons on for the whole network for one worker to serve all.
     *
     * [--except=<sites>]
     * : With --network, leave out these sites, by id and comma-separated: a busy shop with workers of its own.
     *
     * [--queue=<lanes>]
     * : Serve these lanes only, comma-separated, such as search,mail. All lanes when left out.
     *
     * [--batch=<count>]
     * : How many jobs to run, one after another, before the worker looks at its memory and the next site has its turn.
     * ---
     * default: 100
     * ---
     *
     * [--sleep=<seconds>]
     * : With --loop, how long to wait when nothing is due.
     * ---
     * default: 3
     * ---
     *
     * [--max-jobs=<count>]
     * : Stop after this many jobs.
     *
     * [--max-time=<seconds>]
     * : Stop after running this long.
     *
     * [--memory=<megabytes>]
     * : Stop when the process uses more memory than this. PHP's memory_limit is raised to hold it where the host allows; where not, the worker stops at four fifths of that limit.
     * ---
     * default: 256
     * ---
     *
     * ## EXAMPLES
     *
     *     # Run what is due now, then stop:
     *     wp orillacart jobs work
     *
     *     # A worker for Supervisor, restarted every hour:
     *     wp orillacart jobs work --loop --max-time=3600
     *
     *     # A worker for emails only:
     *     wp orillacart jobs work --loop --queue=mail
     *
     *     # One worker for every shop of a network:
     *     wp orillacart jobs work --network --loop --max-time=3600
     *
     *     # A cron line for the network but its busy site 7, which has its own worker:
     *     wp orillacart jobs work --network --except=7 --max-time=55
     *
     * @param list<string>               $args
     * @param array<string, string|bool> $options
     */
    public function work(array $args, array $options): void
    {
        $queues = \is_string($options['queue'] ?? null) ? array_values(array_filter(array_map(trim(...), explode(',', $options['queue'])), static fn(string $lane): bool => $lane !== '')) : [];
        $unknown = array_diff($queues, $this->handlers->queues());
        if ($unknown !== []) {
            \WP_CLI::error(\sprintf('No such lane: %s. The lanes are %s.', implode(', ', $unknown), implode(', ', $this->handlers->queues())));
        }
        $batch = max(1, (int) ($options['batch'] ?? 100));
        $sleep = max(1, (int) ($options['sleep'] ?? 3));
        $loop = ($options['loop'] ?? false) !== false;
        $maxJobs = isset($options['max-jobs']) ? max(1, (int) $options['max-jobs']) : null;
        $maxTime = isset($options['max-time']) ? max(1, (int) $options['max-time']) : null;
        $asked = max(32, (int) ($options['memory'] ?? 256)) * 1024 * 1024;
        // Room for what was asked, where the host lets a process raise its own limit; the worker then stops at
        // what it got, never past it.
        $wanted = WorkerMemory::wanted($asked, (string) \ini_get('memory_limit'));
        if ($wanted !== null) {
            ini_set('memory_limit', (string) $wanted);
        }
        $memory = WorkerMemory::limit($asked, (string) \ini_get('memory_limit'));

        $network = ($options['network'] ?? false) !== false;
        if ($network && !$this->sites->network()) {
            \WP_CLI::error('This site is not a network: run it without --network.');
        }
        $except = \is_string($options['except'] ?? null) ? array_values(array_filter(array_map(trim(...), explode(',', $options['except'])), static fn(string $site): bool => $site !== '')) : [];
        if ($except !== [] && !$network) {
            \WP_CLI::error('--except leaves sites out of --network: add --network, or name the site with --url.');
        }
        if (array_filter($except, static fn(string $site): bool => !ctype_digit($site)) !== []) {
            \WP_CLI::error('--except takes site ids, such as --except=7,12.');
        }
        $except = array_map(intval(...), $except);

        $startedAt = $this->clock->now();
        $started = microtime(true);
        $name = gethostname() . ':' . getmypid();
        $stop = false;
        if ($loop && \function_exists('pcntl_async_signals')) {
            pcntl_async_signals(true);
            foreach ([SIGTERM, SIGINT, SIGQUIT] as $signal) {
                pcntl_signal($signal, static function () use (&$stop): void {
                    $stop = true;
                });
            }
        }

        $done = 0;
        /** @var array<string, array{at: float, on: ?string}> $heartbeats when each site last heard from the worker, and what it was on */
        $heartbeats = [];
        // Told at once when it starts on something else, as that may take long; else every few seconds.
        $beat = function (JobWorkers $workers, string $site, ?StartedJob $working) use ($loop, $name, $queues, $startedAt, &$done, &$heartbeats): void {
            $told = $heartbeats[$site] ?? null;
            if ($loop && ($told === null || $told['on'] !== $working?->type || microtime(true) - $told['at'] >= JobWorkers::HEARTBEAT_SECONDS)) {
                $workers->heartbeat($name, $queues, $startedAt, $working, $done, memory_get_usage(true));
                $heartbeats[$site] = ['at' => microtime(true), 'on' => $working?->type];
            }
        };
        // A turn at a site's queue; with it, whether the site asked its workers to restart. A signal stops it between
        // two jobs, and so does the time it may run.
        $serve = function (JobRunner $runner, JobWorkers $workers, string $site) use ($beat, $queues, $batch, $name, $loop, $startedAt, $started, $maxTime, &$stop): array {
            $run = $runner->work(
                $queues,
                $batch,
                $name,
                static fn(StartedJob $job) => $beat($workers, $site, $job),
                static function () use (&$stop, $maxTime, $started): bool {
                    return !$stop && ($maxTime === null || microtime(true) - $started < $maxTime);
                },
            );
            if ($run->count() === 0) {
                $beat($workers, $site, null);
            }
            // What the batch logged is written now, not when the worker stops hours later.
            do_action('orillacart_jobs_worked', $run);

            return [$run, $loop && $workers->shouldRestart($startedAt)];
        };
        $sites = [];
        $sitesAt = 0.0;
        /** @var array<int, string> $warnedApart the sites the worker last said it leaves to workers of their own */
        $warnedApart = [];
        // Why the worker stops, if it should now: the limits are looked at after every site's turn, not once a round.
        $why = function (bool $restart, int $ran) use (&$stop, &$done, $maxJobs, $maxTime, $started, $memory, $loop): string|false|null {
            return match (true) {
                $stop => 'asked to stop',
                $maxJobs !== null && $done >= $maxJobs => "ran {$done} jobs",
                $maxTime !== null && microtime(true) - $started >= $maxTime => "ran {$maxTime} seconds",
                memory_get_usage(true) > $memory => 'reached its memory limit',
                $restart => 'asked to restart, or the plugin was updated',
                !$loop && $ran === 0 => null,
                default => false,
            };
        };
        try {
            while (true) {
                // WordPress keeps posts, terms and options for the life of the process: read them afresh each batch.
                // Without --loop too: what is due now may be thousands of batches (PLAN 1024).
                if (\function_exists('wp_cache_flush_runtime')) {
                    wp_cache_flush_runtime();
                }
                $reason = false;
                if ($network) {
                    // Sites come and go on a network: look again now and then.
                    if (microtime(true) - $sitesAt >= 60) {
                        $sites = array_values(array_diff($this->sites->sites(), $except));
                        $apart = array_diff_key($this->sites->apart(), array_flip($except));
                        if ($apart !== [] && $apart !== $warnedApart) {
                            \WP_CLI::warning(\sprintf('Not served: %s. Their add-ons or theme would be missing from their jobs, and this site\'s would run there: give each a worker of its own (--url), or turn the add-ons on for the whole network. Each one\'s Jobs screen says so too.', self::leftOutList($apart)));
                        }
                        $warnedApart = $apart;
                        // Told on each one, for its Jobs screen and `jobs status` there, while this worker runs.
                        if ($loop) {
                            foreach ($apart as $site => $because) {
                                $this->turns->on($site, static fn(JobRunner $runner, JobWorkers $workers) => $workers->leftOut($name, $because));
                            }
                        }
                        $sitesAt = microtime(true);
                    }
                    $this->sites->chores();
                    $run = new JobRun();
                    $restart = false;
                    foreach ($sites as $site) {
                        $turn = $this->turns->on($site, static fn(JobRunner $runner, JobWorkers $workers): array => $serve($runner, $workers, (string) $site));
                        if ($turn === null) {
                            continue;
                        }
                        [$ran, $asked] = $turn;
                        $restart = $restart || $asked;
                        if ($ran->count() > 0) {
                            \WP_CLI::log(\sprintf('Site #%d: done %d, to retry %d, failed %d.', $site, $ran->done, $ran->retried, $ran->failed));
                        }
                        $run = new JobRun($run->done + $ran->done, $run->retried + $ran->retried, $run->failed + $ran->failed);
                        $done += $ran->count();
                        $reason = $why($restart, 1);
                        if ($reason !== false) {
                            break;
                        }
                    }
                } else {
                    [$run, $restart] = $serve($this->runner, $this->workers, '');
                    if ($run->count() > 0) {
                        \WP_CLI::log(\sprintf('Done %d, to retry %d, failed %d.', $run->done, $run->retried, $run->failed));
                    }
                    $done += $run->count();
                }
                // Once a round the worker looks for itself whether it should stop: a network worker that served no
                // site (none at its build after an update) never read the restart flag, and one asked for nothing
                // would run the old code for hours after the plugin was updated under it.
                if ($reason === false && $loop && !$restart) {
                    $restart = $this->sites->outdated() || ($network && $this->workers->shouldRestart($startedAt));
                }
                if ($reason === false) {
                    $reason = $why($restart, $run->count());
                }
                if ($reason === null) {
                    \WP_CLI::success('Nothing is due.');

                    return;
                }
                if ($reason !== false) {
                    \WP_CLI::log("The worker stops: {$reason}.");

                    return;
                }
                if ($run->count() === 0) {
                    sleep($sleep);
                }
            }
        } finally {
            if ($loop) {
                if ($network) {
                    foreach (array_keys($heartbeats) as $site) {
                        $this->turns->on((int) $site, static fn(JobRunner $runner, JobWorkers $workers) => $workers->stopped($name));
                    }
                } else {
                    $this->workers->stopped($name);
                }
            }
        }
    }

    /**
     * Asks every running worker to finish its batch and stop, as after a deploy; the supervisor starts them on the
     * new code.
     *
     * @param list<string>               $args
     * @param array<string, string|bool> $options
     */
    public function restart(array $args, array $options): void
    {
        $this->workers->restart();
        \WP_CLI::success('The workers stop after their batch.');
    }

    /**
     * Shows what waits in each lane, the running workers and the failed jobs.
     *
     * @param list<string>               $args
     * @param array<string, string|bool> $options
     */
    public function status(array $args, array $options): void
    {
        $waiting = $this->queue->waitingByType($this->clock->now());
        $rows = [];
        foreach ($this->handlers->types() as $type) {
            $lane = $waiting[$type] ?? null;
            $rows[] = [
                'type' => $type,
                'lane' => $this->handlers->get($type)::queue(),
                'due' => $lane->due ?? 0,
                'running' => $lane->running ?? 0,
                'to retry' => $lane->retrying ?? 0,
                'later' => $lane->later ?? 0,
                'failed' => $this->failed->count($type),
            ];
        }
        \WP_CLI\Utils\format_items('table', $rows, ['type', 'lane', 'due', 'running', 'to retry', 'later', 'failed']);

        $workers = $this->workers->workers();
        \WP_CLI::log(\sprintf('Workers running: %d', \count($workers)));
        foreach ($workers as $worker) {
            \WP_CLI::log(\sprintf('  %s (%s): %d jobs, %d MB%s', $worker->name, $worker->queues === [] ? 'all lanes' : implode(', ', $worker->queues), $worker->jobsDone, intdiv($worker->memory, 1024 * 1024), $worker->working === null ? '' : ", on {$worker->working}"));
        }
        $cron = $this->workers->cronRanAt();
        \WP_CLI::log('WP-Cron last ran: ' . ($cron === null ? 'never' : UtcDateTimeType::text($cron) . ' UTC'));
        $left = $this->workers->leftOutBy();
        if ($left !== null) {
            \WP_CLI::warning(\sprintf('The network worker %s leaves this site out: its %s are not the ones the worker loaded. Give it a worker of its own (--url).', $left->worker, $left->reason === JobSites::THEME ? 'theme is' : 'plugins'));
        }
        if ($this->sites->network()) {
            $apart = $this->sites->apart();
            \WP_CLI::log('A network worker started on this site leaves out: ' . ($apart === [] ? 'no site' : self::leftOutList($apart)));
        }
    }

    /** @param array<int, string> $apart why each site is left out, by id */
    private static function leftOutList(array $apart): string
    {
        $list = [];
        foreach ($apart as $site => $why) {
            $list[] = \sprintf('#%d (%s)', $site, $why === JobSites::THEME ? 'another theme' : 'plugins of its own');
        }

        return implode(', ', $list);
    }

    /**
     * Lists the failed jobs, newest first.
     *
     * ## OPTIONS
     *
     * [--type=<type>]
     * : Only jobs of this type, such as search.index.
     *
     * [--limit=<count>]
     * : How many.
     * ---
     * default: 50
     * ---
     *
     * @param list<string>               $args
     * @param array<string, string|bool> $options
     */
    public function failed(array $args, array $options): void
    {
        $type = \is_string($options['type'] ?? null) ? $options['type'] : null;
        $rows = [];
        foreach ($this->failed->list($type, max(1, (int) ($options['limit'] ?? 50))) as $job) {
            $rows[] = ['id' => $job->id, 'type' => $job->type, 'key' => $job->uniqueKey ?? '', 'attempts' => $job->attempts, 'failed_at' => $job->failedAt, 'error' => $job->error];
        }
        \WP_CLI\Utils\format_items('table', $rows, ['id', 'type', 'key', 'attempts', 'failed_at', 'error']);
    }

    /**
     * Puts failed jobs back in their queue with fresh attempts.
     *
     * ## OPTIONS
     *
     * [<id>...]
     * : The failed jobs' ids.
     *
     * [--all]
     * : Every failed job.
     *
     * @param list<string>               $args
     * @param array<string, string|bool> $options
     */
    public function retry(array $args, array $options): void
    {
        \WP_CLI::success(\sprintf('Queued %d jobs again.', $this->jobs->retryFailed($this->ids($args, $options))));
    }

    /**
     * Deletes failed jobs.
     *
     * ## OPTIONS
     *
     * [<id>...]
     * : The failed jobs' ids.
     *
     * [--all]
     * : Every failed job.
     *
     * @param list<string>               $args
     * @param array<string, string|bool> $options
     */
    public function forget(array $args, array $options): void
    {
        \WP_CLI::success(\sprintf('Deleted %d failed jobs.', $this->jobs->forgetFailed($this->ids($args, $options))));
    }

    /**
     * @param list<string>               $args
     * @param array<string, string|bool> $options
     *
     * @return list<string>|null
     */
    private function ids(array $args, array $options): ?array
    {
        if (($options['all'] ?? false) !== false) {
            return null;
        }
        if ($args === []) {
            \WP_CLI::error('Name the failed jobs by id, or pass --all.');
        }

        return array_values(array_filter($args, static fn(string $id): bool => preg_match(JobKey::ID, $id) === 1));
    }
}
