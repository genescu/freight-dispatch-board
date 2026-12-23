<?php

declare(strict_types=1);

namespace App\Dispatch\Infrastructure\Http\Board;

use App\Dispatch\Application\Command\AdvanceShipment;
use App\Dispatch\Application\Command\AdvanceShipmentHandler;
use App\Dispatch\Application\Command\AssignShipment;
use App\Dispatch\Application\Command\AssignShipmentHandler;
use App\Dispatch\Application\Command\CreateShipment;
use App\Dispatch\Application\Command\CreateShipmentHandler;
use App\Dispatch\Application\Command\FailShipment;
use App\Dispatch\Application\Command\FailShipmentHandler;
use App\Dispatch\Application\Command\Step;
use App\Dispatch\Application\Port\ConcurrentChange;
use App\Dispatch\Application\Query\BoardQuery;
use App\Dispatch\Domain\Exception\DispatchRuleViolation;
use App\Dispatch\Domain\Exception\InvalidValue;
use App\Dispatch\Domain\Exception\NotFound;
use App\Dispatch\Infrastructure\Live\MercureBoardPublisher;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The HTML board. Forms post here, the controller runs the use case and redirects back (Turbo morphs the page);
 * other browsers get the change over Mercure.
 */
final class BoardController extends AbstractController
{
    private const string UUID = '[0-9a-fA-F-]{36}';

    #[Route('/', name: 'board', methods: ['GET'])]
    public function index(BoardQuery $query): Response
    {
        return $this->render('board/index.html.twig', [
            'board' => $query->board(),
            'topic' => MercureBoardPublisher::TOPIC,
        ]);
    }

    #[Route('/shipments', name: 'board_create', methods: ['POST'])]
    public function create(Request $request, CreateShipmentHandler $handler): RedirectResponse
    {
        return $this->run($request, function () use ($request, $handler): string {
            $weight = filter_var($request->request->getString('weightKg'), \FILTER_VALIDATE_INT);
            if ($weight === false) {
                throw new InvalidValue('Weight must be a whole number of kilograms.');
            }

            $handler(new CreateShipment(
                $request->request->getString('origin'),
                $request->request->getString('destination'),
                $weight,
            ));

            return 'Shipment created.';
        });
    }

    #[Route('/shipments/{id}/assign', name: 'board_assign', requirements: [
        'id' => self::UUID,
    ], methods: ['POST'])]
    public function assign(string $id, Request $request, AssignShipmentHandler $handler): RedirectResponse
    {
        return $this->run($request, static function () use ($id, $request, $handler): string {
            $handler(new AssignShipment(
                $id,
                $request->request->getString('driverId'),
                $request->request->getString('vehicleId'),
            ));

            return 'Shipment assigned.';
        });
    }

    #[Route('/shipments/{id}/step/{step}', name: 'board_step', requirements: [
        'id' => self::UUID,
        'step' => 'pick-up|depart|deliver',
    ], methods: ['POST'])]
    public function step(string $id, Step $step, Request $request, AdvanceShipmentHandler $handler): RedirectResponse
    {
        return $this->run($request, static function () use ($id, $step, $handler): string {
            $handler(new AdvanceShipment($id, $step));

            return \sprintf('%s done.', $step->label());
        });
    }

    #[Route('/shipments/{id}/fail', name: 'board_fail', requirements: [
        'id' => self::UUID,
    ], methods: ['POST'])]
    public function fail(string $id, Request $request, FailShipmentHandler $handler): RedirectResponse
    {
        return $this->run($request, static function () use ($id, $request, $handler): string {
            $handler(new FailShipment($id, $request->request->getString('reason')));

            return 'Shipment marked as failed.';
        });
    }

    /**
     * @param callable(): string $action returns the success message
     */
    private function run(Request $request, callable $action): RedirectResponse
    {
        if (! $this->isCsrfTokenValid('board', $request->request->getString('_token'))) {
            throw new BadRequestHttpException('The form could not be verified; reload the page.');
        }

        try {
            $this->addFlash('success', $action());
        } catch (DispatchRuleViolation|InvalidValue|ConcurrentChange $refused) {
            $this->addFlash('error', $refused->getMessage());
        } catch (NotFound $missing) {
            throw $this->createNotFoundException($missing->getMessage(), $missing);
        }

        return $this->redirectToRoute('board', [], Response::HTTP_SEE_OTHER);
    }
}
