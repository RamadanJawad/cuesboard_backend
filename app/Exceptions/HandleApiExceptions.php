<?php


namespace App\Exceptions;


use Exception;
use Throwable;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response as ResponseStatus;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

class HandleApiExceptions
{
    private $response;

    public function handleError($exception)
    {
        if ($exception instanceof \Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException) {
            return $this->tooManyRequestsHttpException($exception);
        }
        $shortName = lcfirst((new \ReflectionClass($exception))->getShortName());
        if (method_exists($this, $shortName)) {
            return $this->$shortName($exception);
        }
        return $this->internalServerError($exception);
    }

    /**
     * @return mixed
     */
    public function getResponse()
    {
        return $this->response;
    }

    private function notFoundHttpException()
    {
        return Response::errorResponse('Not Found', null, ResponseStatus::HTTP_NOT_FOUND);
    }

    private function modelNotFoundException()
    {
        return Response::errorResponse('Item not Found', null, ResponseStatus::HTTP_NOT_FOUND);
    }

    private function internalServerError(Throwable $exception)
    {
        Log::error('Unhandled API exception.', ['exception_type' => get_class($exception)]);

        if (! config('app.debug')) {
            return Response::errorResponse(
                'Internal Server Error',
                null,
                ResponseStatus::HTTP_INTERNAL_SERVER_ERROR,
            );
        }

        $trace = collect($exception->getTrace())
            ->take(20)
            ->map(fn (array $frame): array => array_filter([
                'file' => $frame['file'] ?? null,
                'line' => $frame['line'] ?? null,
                'function' => isset($frame['class'])
                    ? $frame['class'].'::'.($frame['function'] ?? '')
                    : ($frame['function'] ?? null),
            ], fn ($value) => $value !== null))
            ->values()
            ->all();

        return Response::errorResponse(
            $exception->getMessage() ?: 'Unhandled exception',
            [
                'exception' => get_class($exception),
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
                'trace' => $trace,
            ],
            ResponseStatus::HTTP_INTERNAL_SERVER_ERROR,
        );
    }

    private function authenticationException(Exception $exception)
    {
        return Response::errorResponse("Unauthenticated", null, ResponseStatus::HTTP_UNAUTHORIZED);
    }

    private function validationException(Exception $exception)
    {
        $errors = $exception->validator->errors();
        $data = [];
        foreach ($errors->toArray() as $field => $error) {
            $data[] = [
                "field" => $field,
                "msg"   => $error[0]
            ];
        }
        return Response::errorResponse($errors->first(), $data, ResponseStatus::HTTP_UNPROCESSABLE_ENTITY);
    }

    private function badRequestHttpException(Exception $exception)
    {
        return Response::errorResponse($exception->getMessage(), null, $exception->getCode());
    }

    private function noPermissionException(Exception $exception)
    {
        return Response::errorResponse($exception->getMessage(), null, ResponseStatus::HTTP_FORBIDDEN);
    }

    private function notAcceptableException(Exception $exception)
    {
        return Response::errorResponse($exception->getMessage(), null, ResponseStatus::HTTP_NOT_ACCEPTABLE);
    }

    private function conflictHttpException(Exception $exception)
    {
        return Response::errorResponse($exception->getMessage(), null, ResponseStatus::HTTP_CONFLICT);
    }

    private function methodNotAllowedHttpException(Exception $exception)
    {
        return Response::errorResponse('Method Not Allowed', null, ResponseStatus::HTTP_METHOD_NOT_ALLOWED);
    }

    private function tooManyRequestsHttpException(Exception $exception)
    {
        return Response::errorResponse(
            'Too many requests. Please try again later.',
            null,
            ResponseStatus::HTTP_TOO_MANY_REQUESTS,
        );
    }

    private function authorizationException(Exception $exception)
    {
        return $this->noPermissionException($exception);
    }

    private function accessDeniedHttpException(Exception $exception)
    {
        return Response::errorResponse($exception->getMessage(), null, ResponseStatus::HTTP_FORBIDDEN);
    }

    private function httpException(Throwable $exception)
    {
        $status = $exception instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface
            ? $exception->getStatusCode()
            : ResponseStatus::HTTP_INTERNAL_SERVER_ERROR;

        if ($status >= ResponseStatus::HTTP_INTERNAL_SERVER_ERROR) {
            return $this->internalServerError($exception);
        }

        return Response::errorResponse($exception->getMessage() ?: 'Request failed', null, $status);
    }
}
