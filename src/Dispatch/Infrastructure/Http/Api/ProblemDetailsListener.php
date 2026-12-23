<?php

declare(strict_types=1);

namespace App\Dispatch\Infrastructure\Http\Api;

use App\Dispatch\Application\Port\ConcurrentChange;
use App\Dispatch\Domain\Exception\DispatchRuleViolation;
use App\Dispatch\Domain\Exception\InvalidValue;
use App\Dispatch\Domain\Exception\NotFound;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Validator\Exception\ValidationFailedException;

/**
 * Turns every error under /api into application/problem+json (RFC 9457) with a stable status code:
 * 404 unknown id, 409 business rule or concurrent change, 422 invalid input.
 */
#[AsEventListener]
final readonly class ProblemDetailsListener
{
    public function __construct(
        private LoggerInterface $logger,
    ) {}

    public function __invoke(ExceptionEvent $event): void
    {
        if (! str_starts_with($event->getRequest()->getPathInfo(), '/api/')) {
            return;
        }

        $error = $event->getThrowable();
        [$status, $detail] = match (true) {
            $error instanceof NotFound => [Response::HTTP_NOT_FOUND, $error->getMessage()],
            $error instanceof DispatchRuleViolation, $error instanceof ConcurrentChange => [Response::HTTP_CONFLICT, $error->getMessage()],
            $error instanceof InvalidValue => [Response::HTTP_UNPROCESSABLE_ENTITY, $error->getMessage()],
            $error instanceof HttpExceptionInterface => [$error->getStatusCode(), $this->httpDetail($error)],
            default => [Response::HTTP_INTERNAL_SERVER_ERROR, 'Unexpected error.'],
        };

        if ($status >= Response::HTTP_INTERNAL_SERVER_ERROR) {
            $this->logger->error('API request failed: {message}', [
                'message' => $error->getMessage(),
                'exception' => $error,
            ]);
        }

        $problem = [
            'type' => 'about:blank',
            'title' => Response::$statusTexts[$status] ?? 'Error',
            'status' => $status,
            'detail' => $detail,
        ];
        $violations = $this->violations($error);
        if ($violations !== []) {
            $problem['violations'] = $violations;
        }

        $event->setResponse(new JsonResponse($problem, $status, [
            'Content-Type' => 'application/problem+json',
        ]));
    }

    private function httpDetail(\Throwable $error): string
    {
        return $error->getPrevious() instanceof ValidationFailedException
            ? 'The request body is not valid.'
            : $error->getMessage();
    }

    /**
     * @return list<array{field: string, message: string}>
     */
    private function violations(\Throwable $error): array
    {
        $previous = $error->getPrevious();
        if (! $previous instanceof ValidationFailedException) {
            return [];
        }

        $list = [];
        foreach ($previous->getViolations() as $violation) {
            $list[] = [
                'field' => $violation->getPropertyPath(),
                'message' => (string) $violation->getMessage(),
            ];
        }

        return $list;
    }
}
