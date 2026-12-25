<?php

declare(strict_types=1);

namespace OrillaCart\Assistant\Infrastructure;

use OrillaCart\Assistant\Application\Dto\Caller;
use OrillaCart\Assistant\Application\Dto\ToolDefinition;
use OrillaCart\Assistant\Application\Dto\ToolOutcome;
use OrillaCart\Audit\Application\ChangeLog;
use OrillaCart\Audit\Application\Dto\RecordedChange;
use OrillaCart\Shared\Http\Routing\RouteDefinition;
use Psr\Log\LoggerInterface;

/**
 * The change log's lines for the tools that are no route of the shop's: WordPress's and the add-ons'. A tool that
 * changes something is written there whatever way its call ended: one that refused or failed may have changed a part
 * before it did, so its line says which of the two it was.
 */
final readonly class ToolCallLog
{
    /** What a call left out of its line: a file's bytes. */
    private const string BYTES = 'file_base64';

    public function __construct(private ChangeLog $log, private LoggerInterface $logger) {}

    /**
     * @param array<string, mixed>    $arguments
     * @param \Closure(): ToolOutcome $run       the call
     */
    public function around(ToolDefinition $tool, array $arguments, Caller $caller, \Closure $run): ToolOutcome
    {
        if ($tool->readOnly) {
            return $run();
        }
        unset($arguments[self::BYTES]);
        $ended = 'failed';
        try {
            $outcome = $run();
            $ended = $outcome->isError() ? 'refused' : null;

            return $outcome;
        } finally {
            // First, so an argument of that name says nothing in its place.
            $values = $ended === null ? $arguments : ['call_ended' => $ended] + $arguments;
            try {
                $this->log->record(RecordedChange::by($caller->userId, 'CALL', '/assistant/' . $tool->name, '/assistant/' . $tool->name, $values)->via(RouteDefinition::VIA_ASSISTANT, $caller->keyName));
            } catch (\Throwable $e) {
                $this->logger->error('The change log could not record the tool {tool}: {message}', ['tool' => $tool->name, 'message' => $e->getMessage()]);
            }
        }
    }
}
