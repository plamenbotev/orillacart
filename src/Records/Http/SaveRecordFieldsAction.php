<?php

declare(strict_types=1);

namespace OrillaCart\Records\Http;

use OrillaCart\Records\Application\Dto\SaveRecordFields;
use OrillaCart\Records\Application\RecordFields;
use OrillaCart\Shared\Http\HttpException;
use OrillaCart\Shared\Http\Input\PathParameter;
use OrillaCart\Shared\Http\Input\RequestMapper;
use OrillaCart\Shared\Http\Output\JsonResponder;
use OrillaCart\Shared\Http\Routing\Route;
use OrillaCart\Shared\Http\Routing\Tool;
use OrillaCart\Shared\Http\Security\Authorization;
use OrillaCart\Shared\Security\Capability;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Saves an add-on's fields on a product, an order or a customer: the fields sent change, the others stay,
 * null clears one. Each value is checked as the add-on's own write of it would be; a field the add-on
 * declared read-only is refused. Answers the add-on's fields on the record afterwards.
 *
 * Whoever may change the record may change its fields: the catalog's right for a product, the orders' for an
 * order, the customers' for a customer. The route is any staff's; the kind decides here.
 */
#[Tool(area: 'Packages', unasked: 'an extension\'s fields on a product, an order or a customer, as the record\'s screen saves them; nobody is told')]
#[Route('/{kind}/{id}/extensions/{extension}', methods: ['PUT'], capability: Capability::STAFF, requirements: ['kind' => 'products|orders|customers', 'id' => '\d+', 'extension' => '[a-z][a-z0-9_]*'])]
final readonly class SaveRecordFieldsAction implements RequestHandlerInterface
{
    private const array RIGHTS = ['products' => Capability::CATALOG, 'orders' => Capability::ORDERS, 'customers' => Capability::CUSTOMERS];

    public function __construct(private RecordFields $fields, private RequestMapper $input, private JsonResponder $responder, private Authorization $authorization) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $kind = PathParameter::string($request, 'kind');
        // An allow-list: a kind without a right named here is nobody's to change.
        if (!isset(self::RIGHTS[$kind]) || !$this->authorization->isGranted(self::RIGHTS[$kind])) {
            throw HttpException::forbidden();
        }
        $command = $this->input->body($request, SaveRecordFields::class);
        $owner = RecordFields::KINDS[$kind];

        return $this->responder->ok(['fields' => $this->fields->save($owner, PathParameter::id($request), PathParameter::string($request, 'extension'), $command->fields)]);
    }
}
