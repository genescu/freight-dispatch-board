<?php

declare(strict_types=1);

namespace App\Dispatch\Infrastructure\Http\Api;

use Doctrine\DBAL\Connection;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

#[AsController]
final readonly class HealthController
{
    public function __construct(
        private Connection $connection,
    ) {}

    #[Route('/health', name: 'health', methods: ['GET'])]
    public function __invoke(): JsonResponse
    {
        try {
            $this->connection->executeQuery('SELECT 1');
        } catch (\Throwable) {
            return new JsonResponse([
                'status' => 'down',
                'database' => 'unreachable',
            ], 503);
        }

        return new JsonResponse([
            'status' => 'ok',
            'database' => 'up',
        ]);
    }
}
