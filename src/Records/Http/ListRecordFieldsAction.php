<?php

declare(strict_types=1);

namespace OrillaCart\Records\Http;

use OrillaCart\Records\Application\RecordFields;
use OrillaCart\Shared\Http\Input\PathParameter;
use OrillaCart\Shared\Http\Output\JsonResponder;
use OrillaCart\Shared\Http\Routing\Route;
use OrillaCart\Shared\Http\Routing\Tool;
use OrillaCart\Shared\Security\Capability;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * The fields the add-ons declare on products, orders or customers: one section per add-on, with
 * each field's kind, label, help, choices and whether it is required or read-only. The admin builds the
 * "Extensions" section of the record's screen from it; a record's values are under extensions.<id> in every staff
 * answer that is the record: its view, and the answers to its changes alike. Nothing changes.
 */
#[Tool(area: 'Packages')]
#[Route('/record-fields/{kind}', methods: ['GET'], capability: Capability::STAFF, requirements: ['kind' => 'products|orders|customers'])]
final readonly class ListRecordFieldsAction implements RequestHandlerInterface
{
    public function __construct(private RecordFields $fields, private JsonResponder $responder) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return $this->responder->ok(['sections' => $this->fields->shown(RecordFields::KINDS[PathParameter::string($request, 'kind')] ?? 'product')]);
    }
}
