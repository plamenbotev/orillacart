<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Extensions;

use OrillaCart\Extension\Privacy\HoldsPersonalData;
use Psr\Log\LoggerInterface;

/**
 * The add-ons that keep something of people (design 84, PLAN 1303). One that fails ends the privacy request, which
 * never looks done without its part.
 */
final readonly class AddOnHolders
{
    public function __construct(private WordPressExtensions $extensions, private LoggerInterface $logger) {}

    /**
     * Those that registered. An add-on left out because its tables are not ready has not, and holds what nobody would
     * be asked for: the request waits for it.
     *
     * @param \Closure(string): AddOnPrivacyFailed $failed
     *
     * @return list<HoldsPersonalData>
     */
    public function all(\Closure $failed): array
    {
        $holders = $this->extensions->personalDataHolders();
        $missing = $this->extensions->withoutTheirTables();

        return $missing === [] ? $holders : throw $failed(implode('", "', $missing));
    }

    /**
     * @template T
     *
     * @param \Closure(): T $ask
     * @param \Closure(string, \Throwable): AddOnPrivacyFailed $failed
     *
     * @return T
     */
    public function ask(string $addOn, \Closure $ask, \Closure $failed): mixed
    {
        try {
            return $ask();
        } catch (\Throwable $e) {
            // Without the person: the log keeps no more of them than the add-on's own words do.
            $this->logger->error('The add-on "{id}" failed on a privacy request, which is not done until it succeeds: {message}', ['id' => $addOn, 'message' => $e->getMessage(), 'exception' => $e]);

            throw $failed($addOn, $e);
        }
    }
}
