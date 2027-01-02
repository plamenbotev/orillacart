<?php

declare(strict_types=1);

namespace OrillaCart\Search\Application;

use OrillaCart\Jobs\Application\JobWorkers;
use OrillaCart\Search\Application\Dto\ChangeSearchEngine;
use OrillaCart\Search\Application\Dto\SearchEngineView;
use OrillaCart\Search\Domain\EngineSettings;
use OrillaCart\Search\Domain\EngineSettingsRepository;
use OrillaCart\Search\Domain\SearchEngine;

/**
 * The search engine as the settings screen runs it. Switching to OpenSearch first reaches it and prepares its
 * index; the shop then builds every document there and keeps searching its database until that is done. The
 * saved password is kept only while the address and user stay.
 */
final readonly class SearchEngines
{
    public function __construct(
        private EngineSettingsRepository $settings,
        private SearchServer $server,
        private SearchIndexing $indexing,
        private JobWorkers $workers,
    ) {}

    public function current(): SearchEngineView
    {
        return $this->view($this->settings->load());
    }

    /**
     * @param AddressRight $may what the caller may say of where OpenSearch is. Whoever names no address switches to
     *                          the database search only, and the saved address, user, password and index stay as
     *                          they were, for switching back. An address is called on the server's own network
     *                          only as AddressRight::onServerNetwork() says
     */
    public function change(ChangeSearchEngine $command, AddressRight $may): SearchEngineView
    {
        $saved = $this->settings->load();
        $host = trim($command->host);
        if ($command->engine === SearchEngine::Database->value) {
            $settings = $may->names()
                ? new EngineSettings(SearchEngine::Database, $host, trim($command->username), self::password($command, $saved), trim($command->index), serverNetwork: $may->onServerNetwork($host, $saved))
                : new EngineSettings(SearchEngine::Database, $saved->host, $saved->username, $saved->password, $saved->index, serverNetwork: $saved->serverNetwork);
            $this->settings->save($settings);

            return $this->view($settings, true, 'The shop searches its database.');
        }
        if (!$may->names()) {
            return $this->view($saved, false, 'Only the site\'s administrator points the shop at an OpenSearch server.');
        }

        $wrongHost = self::hostProblem($host);
        if ($wrongHost !== null) {
            return $this->view($saved, false, $wrongHost);
        }
        $candidate = new EngineSettings(SearchEngine::OpenSearch, $host, trim($command->username), self::password($command, $saved), trim($command->index), serverNetwork: $may->onServerNetwork($host, $saved));
        $problem = $this->server->prepare($candidate);
        if ($problem !== null) {
            return $this->view($saved, false, $problem);
        }
        $this->settings->save($candidate);
        $queued = $this->indexing->queueEverything();

        return $this->view($candidate, true, \sprintf('OpenSearch answered. %d products are being indexed there; the shop searches its database until they are.', $queued));
    }

    /**
     * Brings OpenSearch's index up to this version's fields, as after an update: documents with fields its index
     * does not know are refused.
     *
     * @return string|null what went wrong; null when ready, or when the shop searches its database
     */
    public function prepareIndex(): ?string
    {
        $settings = $this->settings->load();

        return $settings->engine === SearchEngine::OpenSearch ? $this->server->prepare($settings) : null;
    }

    /** OpenSearch's index is given this version's fields first: a rebuild is how a failed upgrade is mended. */
    public function rebuild(): SearchEngineView
    {
        $problem = $this->prepareIndex();
        if ($problem !== null) {
            return $this->view($this->settings->load(), false, 'OpenSearch\'s index could not be prepared, so nothing was queued: ' . $problem);
        }
        $queued = $this->indexing->queueEverything();

        return $this->view($this->settings->load(), true, \sprintf('%d products are being indexed again.', $queued));
    }

    private function view(EngineSettings $settings, ?bool $works = null, string $message = ''): SearchEngineView
    {
        $status = $this->indexing->status();

        return new SearchEngineView(
            $settings->engine->value,
            $settings->host,
            $settings->username,
            $settings->password !== '',
            $settings->index,
            $settings->ready,
            $status->due,
            $status->later,
            $status->parked,
            $status->nextAt?->format(\DATE_ATOM),
            $works,
            $message,
            $this->workers->serving(IndexProducts::queue()),
        );
    }

    /**
     * The password to save: the one typed, or the saved one while it goes to the same address and user. A saved
     * password never goes to an address or user it was not typed for.
     */
    private static function password(ChangeSearchEngine $command, EngineSettings $saved): string
    {
        if ($command->clearPassword) {
            return '';
        }
        if ($command->password !== '') {
            return $command->password;
        }
        $same = self::address($command->host) === self::address($saved->host) && trim($command->username) === $saved->username;

        return $same ? $saved->password : '';
    }

    private static function address(string $host): string
    {
        return rtrim(mb_strtolower(trim($host)), '/');
    }

    /** What is wrong with an OpenSearch address, for the screen; null for a good one. */
    private static function hostProblem(string $host): ?string
    {
        $parts = parse_url($host);
        if ($parts === false || !\in_array($parts['scheme'] ?? '', ['http', 'https'], true) || ($parts['host'] ?? '') === '') {
            return 'Enter the address OpenSearch listens on, such as https://search.example.com:9200.';
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            return 'Put the user name and password in their own fields, not in the address: it is shown and logged.';
        }
        if (isset($parts['query']) || isset($parts['fragment'])) {
            return 'The address has no query: just the scheme, the host, the port and a path if any.';
        }

        return null;
    }
}
