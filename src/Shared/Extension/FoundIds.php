<?php

declare(strict_types=1);

namespace OrillaCart\Shared\Extension;

use Psr\Log\LoggerInterface;

/**
 * What an add-on's search found, for the lists it widens (products, orders): ids, each once and in order. A search
 * that throws, or answers with anything but ids, is logged and finds nothing, and the list still shows.
 */
final readonly class FoundIds
{
    public function __construct(private LoggerInterface $logger) {}

    /**
     * @param string            $search the search, as the log names it: "The product search marketplace"
     * @param string            $ids    what it should answer, as the log says it: "product ids"
     * @param \Closure(): mixed $ask
     *
     * @return list<int>
     */
    public function of(string $search, string $ids, \Closure $ask): array
    {
        try {
            $answer = $ask();
        } catch (\Throwable $e) {
            $this->logger->error('{what} failed: {message}', ['what' => $search, 'message' => $e->getMessage(), 'exception' => $e]);

            return [];
        }
        $found = [];
        foreach (\is_array($answer) ? $answer : [null] as $id) {
            if (!\is_int($id) || $id < 1) {
                $this->logger->error('{what} answered something other than a list of {ids}; it finds nothing.', ['what' => $search, 'ids' => $ids]);

                return [];
            }
            $found[$id] = $id;
        }
        ksort($found);

        return array_values($found);
    }
}
