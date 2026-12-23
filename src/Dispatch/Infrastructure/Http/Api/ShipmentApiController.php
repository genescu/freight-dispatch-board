<?php

declare(strict_types=1);

namespace App\Dispatch\Infrastructure\Http\Api;

use App\Dispatch\Application\Command\AdvanceShipment;
use App\Dispatch\Application\Command\AdvanceShipmentHandler;
use App\Dispatch\Application\Command\AssignShipment;
use App\Dispatch\Application\Command\AssignShipmentHandler;
use App\Dispatch\Application\Command\CreateShipment;
use App\Dispatch\Application\Command\CreateShipmentHandler;
use App\Dispatch\Application\Command\FailShipment;
use App\Dispatch\Application\Command\FailShipmentHandler;
use App\Dispatch\Application\Command\Step;
use App\Dispatch\Application\Query\BoardQuery;
use App\Dispatch\Application\Query\ShipmentView;
use App\Dispatch\Domain\Shipment\ShipmentStatus;
use App\Dispatch\Infrastructure\Http\Api\Request\AssignShipmentRequest;
use App\Dispatch\Infrastructure\Http\Api\Request\CreateShipmentRequest;
use App\Dispatch\Infrastructure\Http\Api\Request\FailShipmentRequest;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

/**
 * REST API over the same use cases as the board. Errors are application/problem+json (see ProblemDetailsListener).
 */
#[Route('/api', format: 'json')]
#[OA\Tag(name: 'Shipments')]
#[OA\Response(response: 404, description: 'Unknown shipment, driver or vehicle', content: new OA\JsonContent(ref: '#/components/schemas/Problem'))]
final class ShipmentApiController extends AbstractController
{
    private const string UUID = '[0-9a-fA-F-]{36}';

    public function __construct(
        private readonly BoardQuery $query,
    ) {}

    #[Route('/shipments', name: 'api_shipments_list', methods: ['GET'])]
    #[OA\Get(summary: 'List shipments, newest change first')]
    #[OA\Parameter(name: 'status', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['created', 'assigned', 'picked_up', 'in_transit', 'delivered', 'failed']))]
    #[OA\Response(response: 200, description: 'Shipments', content: new OA\JsonContent(type: 'array', items: new OA\Items(ref: new Model(type: ShipmentView::class))))]
    public function list(#[MapQueryParameter] ?ShipmentStatus $status = null): JsonResponse
    {
        return $this->json($this->query->shipments($status));
    }

    #[Route('/shipments', name: 'api_shipments_create', methods: ['POST'])]
    #[OA\Post(summary: 'Create a shipment (status "created")')]
    #[OA\RequestBody(content: new OA\JsonContent(ref: new Model(type: CreateShipmentRequest::class)))]
    #[OA\Response(response: 201, description: 'Created', content: new OA\JsonContent(ref: new Model(type: ShipmentView::class)))]
    #[OA\Response(response: 422, description: 'Invalid input', content: new OA\JsonContent(ref: '#/components/schemas/Problem'))]
    public function create(#[MapRequestPayload] CreateShipmentRequest $request, CreateShipmentHandler $handler): JsonResponse
    {
        $id = $handler(new CreateShipment($request->origin, $request->destination, $request->weightKg));
        $location = $this->generateUrl('api_shipments_show', [
            'id' => $id->value,
        ]);

        return $this->json($this->query->shipment($id->value), Response::HTTP_CREATED, [
            'Location' => $location,
        ]);
    }

    #[Route('/shipments/{id}', name: 'api_shipments_show', requirements: [
        'id' => self::UUID,
    ], methods: ['GET'])]
    #[OA\Get(summary: 'One shipment')]
    #[OA\Response(response: 200, description: 'Shipment', content: new OA\JsonContent(ref: new Model(type: ShipmentView::class)))]
    public function show(string $id): JsonResponse
    {
        return $this->json($this->query->shipment($id));
    }

    #[Route('/shipments/{id}/assign', name: 'api_shipments_assign', requirements: [
        'id' => self::UUID,
    ], methods: ['POST'])]
    #[OA\Post(summary: 'Assign a driver and a vehicle (checks capacity and crew rules)')]
    #[OA\RequestBody(content: new OA\JsonContent(ref: new Model(type: AssignShipmentRequest::class)))]
    #[OA\Response(response: 200, description: 'Assigned', content: new OA\JsonContent(ref: new Model(type: ShipmentView::class)))]
    #[OA\Response(response: 409, description: 'Wrong status, vehicle full, crew conflict or concurrent change', content: new OA\JsonContent(ref: '#/components/schemas/Problem'))]
    public function assign(string $id, #[MapRequestPayload] AssignShipmentRequest $request, AssignShipmentHandler $handler): JsonResponse
    {
        $handler(new AssignShipment($id, $request->driverId, $request->vehicleId));

        return $this->json($this->query->shipment($id));
    }

    #[Route('/shipments/{id}/{step}', name: 'api_shipments_step', requirements: [
        'id' => self::UUID,
        'step' => 'pick-up|depart|deliver',
    ], methods: ['POST'])]
    #[OA\Post(summary: 'Move the shipment one step: pick-up, depart or deliver')]
    #[OA\Response(response: 200, description: 'Moved', content: new OA\JsonContent(ref: new Model(type: ShipmentView::class)))]
    #[OA\Response(response: 409, description: 'The step is not allowed from the current status', content: new OA\JsonContent(ref: '#/components/schemas/Problem'))]
    public function step(string $id, Step $step, AdvanceShipmentHandler $handler): JsonResponse
    {
        $handler(new AdvanceShipment($id, $step));

        return $this->json($this->query->shipment($id));
    }

    #[Route('/shipments/{id}/fail', name: 'api_shipments_fail', requirements: [
        'id' => self::UUID,
    ], methods: ['POST'])]
    #[OA\Post(summary: 'Mark a shipment on its way as failed, with a reason')]
    #[OA\RequestBody(content: new OA\JsonContent(ref: new Model(type: FailShipmentRequest::class)))]
    #[OA\Response(response: 200, description: 'Failed', content: new OA\JsonContent(ref: new Model(type: ShipmentView::class)))]
    #[OA\Response(response: 409, description: 'Not on its way', content: new OA\JsonContent(ref: '#/components/schemas/Problem'))]
    public function fail(string $id, #[MapRequestPayload] FailShipmentRequest $request, FailShipmentHandler $handler): JsonResponse
    {
        $handler(new FailShipment($id, $request->reason));

        return $this->json($this->query->shipment($id));
    }
}
