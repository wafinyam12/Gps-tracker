<?php

namespace App\Http\Middleware;

use App\Models\ApiRequestLog as ApiRequestLogModel;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Exceptions\UnauthorizedException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class ApiRequestLog
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->is('api', 'api/*')) {
            return $next($request);
        }

        $requestId = (string) $request->header('X-Request-ID', '');
        if (! preg_match('/^[A-Za-z0-9._-]{1,64}$/', $requestId)) {
            $requestId = (string) Str::uuid();
        }

        $request->attributes->set('request_id', $requestId);
        $startedAt = hrtime(true);
        try {
            Log::withContext(['request_id' => $requestId]);
        } catch (Throwable) {
            // Correlation context is best effort and must not block the request.
        }

        try {
            try {
                $response = $next($request);
            } catch (Throwable $exception) {
                $status = $this->statusForException($exception);
                $this->persistAuditRecord($request, $requestId, $startedAt, $status, $exception);

                try {
                    Log::error('api.request.exception', [
                        'request_id' => $requestId,
                        'method' => $request->method(),
                        'route' => $this->routeName($request),
                        'status' => $status,
                        'exception_class' => $exception::class,
                    ]);
                } catch (Throwable) {
                    // The framework exception handler still receives the original error.
                }

                throw $exception;
            }

            $response->headers->set('X-Request-ID', $requestId);
            $status = $response->getStatusCode();
            $body = $response instanceof JsonResponse ? $response->getData(true) : [];
            $validationFields = is_array($body) && is_array($body['errors'] ?? null)
                ? $this->safeFieldNames(array_keys($body['errors']))
                : [];

            $this->persistAuditRecord(
                $request,
                $requestId,
                $startedAt,
                $status,
                null,
                $validationFields,
                $request->attributes->get('api_exception_class'),
            );
            $this->logCompletedRequest($request, $requestId, $startedAt, $response, $validationFields);

            return $response;
        } finally {
            try {
                Log::withoutContext();
            } catch (Throwable) {
                // Context cleanup is best effort.
            }
        }
    }

    private function persistAuditRecord(
        Request $request,
        string $requestId,
        int $startedAt,
        int $status,
        ?Throwable $exception,
        array $responseValidationFields = [],
        ?string $exceptionClassOverride = null,
    ): void {
        // Do not replace each intentionally discarded night ping with a database audit row.
        // Only the ping controller can set this attribute; request input cannot set it.
        if ($status === 422 && $exception === null
            && $request->isMethod('POST') && $request->is('api/v1/location/ping')
            && $request->attributes->get('location_ping_outside_working_hours') === true) {
            return;
        }

        try {
            $actor = $request->user();
            $bodyInput = $request->isJson()
                ? $request->json()->all()
                : $request->request->all();
            $fieldNames = array_merge(
                array_keys($request->query->all()),
                array_keys($bodyInput),
                array_keys($request->allFiles()),
            );
            $validationFields = $exception instanceof ValidationException
                ? $this->safeFieldNames(array_keys($exception->errors()))
                : $responseValidationFields;

            ApiRequestLogModel::query()->create([
                'request_id' => $requestId,
                'occurred_at' => now('UTC'),
                'method' => mb_substr($request->method(), 0, 16),
                'route' => mb_substr($this->routeName($request), 0, 255),
                'action' => mb_substr((string) ($request->route()?->getActionName() ?? ''), 0, 255) ?: null,
                'user_id' => $actor?->getAuthIdentifier(),
                'role' => $actor?->getRoleNames()->first(),
                'status' => $status,
                'duration_ms' => round((hrtime(true) - $startedAt) / 1_000_000, 2),
                'field_names' => $this->safeFieldNames($fieldNames),
                'validation_fields' => $validationFields,
                'exception_class' => $exception
                    ? mb_substr($exception::class, 0, 255)
                    : ($exceptionClassOverride ? mb_substr($exceptionClassOverride, 0, 255) : null),
            ]);
        } catch (Throwable) {
            try {
                Log::warning('api.request.audit_persist_failed', ['request_id' => $requestId]);
            } catch (Throwable) {
                // Audit persistence is best effort and must not change API behavior.
            }
        }
    }

    private function logCompletedRequest(
        Request $request,
        string $requestId,
        int $startedAt,
        Response $response,
        array $validationFields,
    ): void {
        try {
            $actor = $request->user();
            $bodyInput = $request->isJson()
                ? $request->json()->all()
                : $request->request->all();
            $fieldNames = array_merge(
                array_keys($request->query->all()),
                array_keys($bodyInput),
                array_keys($request->allFiles()),
            );
            $safeFieldNames = $this->safeFieldNames($fieldNames);
            $context = [
                'request_id' => $requestId,
                'method' => $request->method(),
                'route' => $this->routeName($request),
                'action' => $request->route()?->getActionName(),
                'user_id' => $actor?->getAuthIdentifier(),
                'role' => $actor?->getRoleNames()->first(),
                'status' => $response->getStatusCode(),
                'duration_ms' => round((hrtime(true) - $startedAt) / 1_000_000, 2),
                'field_names' => $safeFieldNames,
                'validation_fields' => $validationFields,
            ];

            $status = $response->getStatusCode();
            $level = $status >= 500 ? 'error' : ($status >= 400 ? 'warning' : 'info');
            Log::log($level, 'api.request.completed', $context);
        } catch (Throwable) {
            // Logging and metadata failures must not change a completed API response.
        }
    }

    private function statusForException(Throwable $exception): int
    {
        if ($exception instanceof ValidationException) {
            return 422;
        }

        if ($exception instanceof AuthenticationException) {
            return 401;
        }

        if ($exception instanceof AuthorizationException || $exception instanceof UnauthorizedException) {
            return 403;
        }

        if ($exception instanceof ModelNotFoundException) {
            return 404;
        }

        if ($exception instanceof HttpExceptionInterface) {
            return $exception->getStatusCode();
        }

        return 500;
    }

    private function routeName(Request $request): string
    {
        return (string) ($request->route()?->uri() ?? $request->path());
    }

    private function safeFieldNames(array $names): array
    {
        return collect($names)
            ->filter(fn ($name) => is_string($name) && preg_match('/^[A-Za-z0-9_.\[\]-]{1,80}$/', $name))
            ->unique()
            ->take(50)
            ->values()
            ->all();
    }
}
