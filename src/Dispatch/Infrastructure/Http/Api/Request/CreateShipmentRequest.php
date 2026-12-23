<?php

declare(strict_types=1);

namespace App\Dispatch\Infrastructure\Http\Api\Request;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class CreateShipmentRequest
{
    public function __construct(
        #[Assert\NotBlank, Assert\Length(min: 2, max: 60)]
        public string $origin,
        #[Assert\NotBlank, Assert\Length(min: 2, max: 60)]
        public string $destination,
        #[Assert\Range(min: 1, max: 40_000)]
        public int $weightKg,
    ) {}
}
