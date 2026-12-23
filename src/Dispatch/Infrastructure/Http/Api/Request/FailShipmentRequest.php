<?php

declare(strict_types=1);

namespace App\Dispatch\Infrastructure\Http\Api\Request;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class FailShipmentRequest
{
    public function __construct(
        #[Assert\NotBlank, Assert\Length(max: 200)]
        public string $reason,
    ) {}
}
