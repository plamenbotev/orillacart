<?php

declare(strict_types=1);

namespace OrillaCart\Assistant\Infrastructure\Descriptions;

use OrillaCart\Assistant\Application\CallDescription;
use OrillaCart\Assistant\Application\Dto\Caller;
use OrillaCart\Assistant\Application\Dto\ToolDefinition;
use OrillaCart\Shared\Security\SecretKeys;

/**
 * What changes for the whole shop: opening it, an "opening soon" page, settings with what each was and becomes, a
 * settings file taken in, the sample data and failed jobs cleared, an email template set back.
 */
final readonly class ShopDescription implements CallDescription
{
    public function __construct(
        private RouteReads $reads,
        private ToldValues $values,
    ) {}

    public function describe(ToolDefinition $tool, array $arguments, Caller $caller): ?string
    {
        return match ($tool->name) {
            'open_shop' => 'Opens the shop: visitors can buy, and the "opening soon" page is gone.',
            'show_opening_soon' => 'Closes the shop behind an "opening soon" page: visitors see it instead of the shop, and cannot buy. You and other managers still see the shop.',
            'import_settings' => $this->archive($arguments),
            'remove_sample_data' => 'Deletes the sample products, categories, customers and orders the shop added, for good; what you made yourself stays.',
            'delete_failed_jobs', 'retry_failed_jobs' => $this->failedJobs($tool, $arguments),
            'reset_email_template' => $this->template($tool, $arguments),
            default => null,
        };
    }

    /**
     * Each section of the file with every setting it changes, from what it is to what it becomes. A section is taken
     * whole, so a setting the file leaves out goes. Its secrets are never taken (SettingsArchive::import()).
     *
     * @param array<string, mixed> $arguments
     */
    private function archive(array $arguments): string
    {
        $file = $arguments['settings_file'] ?? null;
        $sections = \is_array($file) && \is_array($file['settings'] ?? null) ? $file['settings'] : [];
        $now = $this->reads->one('/settings-archive', null)['settings'] ?? null;
        if ($sections === []) {
            return 'Takes in a settings file that holds no settings: nothing changes.';
        }
        $lines = [];
        foreach ($sections as $section => $settings) {
            $title = ToldValues::label((string) $section);
            if (!\is_array($settings)) {
                $lines[] = "{$title}: not a list of settings, so it is refused.";
                continue;
            }
            $was = \is_array($now) && \is_array($now[$section] ?? null) ? $now[$section] : [];
            $settings = SecretKeys::blanked($settings);
            $changes = [];
            // Of the search engine a file changes only which of the two the shop uses.
            $names = $section === 'search' ? ['engine'] : array_keys($settings + $was);
            foreach ($names as $name) {
                $value = $settings[$name] ?? null;
                if ($value !== ToldValues::HIDDEN && !ToldValues::same($value, $was[$name] ?? null)) {
                    $changes[] = '• ' . ToldValues::label((string) $name) . ': ' . $this->values->was((string) $name, $was[$name] ?? null) . ' → ' . $this->values->told((string) $name, $value) . (\array_key_exists($name, $settings) ? '' : ' (left out)');
                }
            }
            $lines[] = "{$title}: " . ($changes === [] ? 'as it is already.' : "\n" . implode("\n", $changes));
        }

        return "Replaces the shop's settings with those in the file, section by section. A section the file does not hold stays as it is, and so do passwords and keys.\n" . implode("\n", $lines);
    }

    /**
     * @param array<string, mixed> $arguments
     */
    private function failedJobs(ToolDefinition $tool, array $arguments): string
    {
        $route = $this->reads->tool('list_failed_jobs');
        $listed = $route === null ? null : $this->reads->read($route->path, $route, [], ['per_page' => 100]);
        $jobs = \is_array($listed['jobs'] ?? null) ? $listed['jobs'] : [];
        $ids = \is_array($arguments['ids'] ?? null) ? array_map(strval(...), array_filter($arguments['ids'], is_scalar(...))) : [];
        $all = Words::yes($arguments, 'all');
        $chosen = $all ? $jobs : array_filter($jobs, static fn(mixed $job): bool => \is_array($job) && \is_scalar($job['id'] ?? null) && \in_array((string) $job['id'], $ids, true));
        $which = $all ? 'every failed job' . (\is_int($listed['total'] ?? null) ? " ({$listed['total']})" : '') : \count($ids) . ' failed ' . (\count($ids) === 1 ? 'job' : 'jobs');
        $lines = [$tool->name === 'retry_failed_jobs'
            ? "Runs {$which} again: each does now what it failed to do, such as emailing a customer or giving money back."
            : "Deletes {$which} for good: they will not be tried again."];
        foreach ($chosen as $job) {
            if (\is_array($job) && \is_string($job['about'] ?? null)) {
                $lines[] = '• ' . Words::plain($job['about']);
            }
        }
        $seen = array_map(static fn(mixed $job): string => \is_array($job) && \is_scalar($job['id'] ?? null) ? (string) $job['id'] : '', $chosen);
        foreach ($all ? [] : array_diff($ids, $seen) as $id) {
            $lines[] = '• Job ' . Words::plain($id) . ', not among the latest 100 that failed: see Shop › Jobs.';
        }
        if ($all && \is_int($listed['total'] ?? null) && $listed['total'] > \count($chosen)) {
            $lines[] = 'And ' . ($listed['total'] - \count($chosen)) . ' more: see Shop › Jobs.';
        }

        return implode("\n", $lines);
    }

    /**
     * @param array<string, mixed> $arguments
     */
    private function template(ToolDefinition $tool, array $arguments): string
    {
        $locale = Words::string($arguments, 'locale');

        return 'Sets the "' . str_replace('_', ' ', Words::string($arguments, 'name')) . '" email back to the shop\'s own template' . ($locale === '' ? '' : " in {$locale}") . ': your changes to it are lost.';
    }
}
