<?php

declare(strict_types=1);

namespace App\Dispatch\Infrastructure\Http\Api;

use App\Dispatch\Application\Query\BoardQuery;
use App\Dispatch\Application\Query\DriverView;
use App\Dispatch\Application\Query\VehicleView;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api', format: 'json')]
#[OA\Tag(name: 'Fleet')]
final class FleetApiController extends AbstractController
{
    public function __construct(
        private readonly BoardQuery $query,
    ) {}

    #[Route('/drivers', name: 'api_drivers', methods: ['GET'])]
    #[OA\Get(summary: 'Drivers and the vehicle they are on')]
    #[OA\Response(response: 200, description: 'Drivers', content: new OA\JsonContent(type: 'array', items: new OA\Items(ref: new Model(type: DriverView::class))))]
    public function drivers(): JsonResponse
    {
        return $this->json($this->query->board()->drivers);
    }

    #[Route('/vehicles', name: 'api_vehicles', methods: ['GET'])]
    #[OA\Get(summary: 'Vehicles with capacity and current load')]
    #[OA\Response(response: 200, description: 'Vehicles', content: new OA\JsonContent(type: 'array', items: new OA\Items(ref: new Model(type: VehicleView::class))))]
    public function vehicles(): JsonResponse
    {
        return $this->json($this->query->board()->vehicles);
    }
}
