<?php

namespace App\Ai\Runtime;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Routing\Redirector;
use Illuminate\Routing\Route;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Exception\HttpException;

/**
 * Valida um payload do agente com o MESMO FormRequest que a tela usa (autorização, prepareForValidation,
 * regras, mensagens e hooks), em vez de regras paralelas que divergem com o tempo.
 */
class FormRequestRunner
{
    /**
     * @param  class-string<FormRequest>  $requestClass
     * @param  array<string, mixed>  $payload
     * @return array{valid: bool, data: array<string, mixed>, errors: array<string, list<string>>}
     */
    public function validate(
        string $requestClass,
        array $payload,
        ?string $routeParameter = null,
        ?Model $record = null,
        ?string $routeName = null,
    ): array {
        $method = $record === null ? 'POST' : 'PUT';
        $base = Request::create('/ai/entity'.($record ? '/'.$record->getKey() : ''), $method, $payload);

        /** @var FormRequest $formRequest */
        $formRequest = $requestClass::createFrom($base);
        $formRequest->setContainer(app());
        $formRequest->setRedirector(app(Redirector::class));
        $formRequest->setUserResolver(fn () => auth()->user());

        if (($routeParameter !== null && $record !== null) || $routeName !== null) {
            $hasParameter = $routeParameter !== null && $record !== null;
            $route = new Route([$method], 'ai/entity'.($hasParameter ? '/{'.$routeParameter.'}' : ''), fn () => null);
            $route->bind($formRequest);

            if ($hasParameter) {
                $route->setParameter($routeParameter, $record);
            }

            if ($routeName !== null) {
                $route->name($routeName);
            }

            $formRequest->setRouteResolver(fn () => $route);
        }

        try {
            $formRequest->validateResolved();
        } catch (ValidationException $exception) {
            return ['valid' => false, 'data' => [], 'errors' => $exception->errors()];
        } catch (HttpException|AuthorizationException) {
            return ['valid' => false, 'data' => [], 'errors' => ['_' => ['Sem permissão para esta operação.']]];
        }

        return ['valid' => true, 'data' => $formRequest->validated(), 'errors' => []];
    }
}
