<?php

declare(strict_types=1);

namespace OrillaCart\Platform\Doctrine\StrictMysqli;

use Doctrine\DBAL\Driver\Middleware\AbstractStatementMiddleware;
use Doctrine\DBAL\Driver\Result as ResultInterface;
use Doctrine\DBAL\Driver\Statement as StatementInterface;

final class Statement extends AbstractStatementMiddleware
{
    public function __construct(StatementInterface $wrappedStatement, private readonly LostTransaction $transaction)
    {
        parent::__construct($wrappedStatement);
    }

    public function execute(): ResultInterface
    {
        return new Result($this->transaction->during(fn(): ResultInterface => StrictErrors::run(fn(): ResultInterface => parent::execute())));
    }
}
