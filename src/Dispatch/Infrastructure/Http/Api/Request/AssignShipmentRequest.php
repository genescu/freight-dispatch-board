<?php

declare(strict_types=1);

namespace App\Dispatch\Infrastructure\Http\Api\Request;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class AssignShipmentRequest
{
    public function __construct(
        #[Assert\Uuid(strict: false)]
        public string $driverId,
        #[Assert\Uuid(strict: false)]
        public string $vehicleId,
    ) {}
}
