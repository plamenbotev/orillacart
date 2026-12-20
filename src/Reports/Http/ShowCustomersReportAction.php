<?php

declare(strict_types=1);

namespace OrillaCart\Reports\Http;

use OrillaCart\Reports\Application\Dto\ReportQuery;
use OrillaCart\Reports\Application\Reports;
use OrillaCart\Shared\Http\Input\RequestMapper;
use OrillaCart\Shared\Http\Output\JsonResponder;
use OrillaCart\Shared\Http\Routing\Route;
use OrillaCart\Shared\Http\Security\RouteAccess;
use OrillaCart\Shared\Security\Capability;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/** Reports new and returning customers over a period, and those who spent the most; nothing changes. */
#[Route('/reports/customers', methods: ['GET'], capability: Capability::VIEW_REPORTS)]
final readonly class ShowCustomersReportAction implements RequestHandlerInterface
{
    public function __construct(
        private Reports $reports,
        private RequestMapper $input,
        private JsonResponder $responder,
        private RouteAccess $access,
    ) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $report = $this->reports->customers($this->input->query($request, ReportQuery::class));

        return $this->responder->ok($this->access->mayShow($report) ? $report : $report->withoutNames());
    }
}
