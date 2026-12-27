<?php

declare(strict_types=1);

namespace OrillaCart\Returns\Application\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/** Whether the withdrawal is theirs, from whoever followed the link in its acknowledgement. */
final readonly class AnswerWithdrawal
{
    public function __construct(
        #[\SensitiveParameter]
        #[Assert\NotBlank]
        #[Assert\Length(max: 200)]
        public string $token,
        public bool $mine,
    ) {}
}
