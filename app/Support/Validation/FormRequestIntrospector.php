<?php

declare(strict_types=1);

namespace App\Support\Validation;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Throwable;

/**
 * Regras e rótulos de um FormRequest sem uma requisição HTTP real (para descrever campos de uma tela).
 */
final class FormRequestIntrospector
{
    /**
     * @param  class-string<FormRequest>  $requestClass
     * @return array<string, mixed>
     */
    public static function rules(string $requestClass, ?string $routeName = null): array
    {
        try {
            $request = self::make($requestClass, $routeName);

            return method_exists($request, 'rules') ? (array) app()->call([$request, 'rules']) : [];
        } catch (Throwable $exception) {
            report($exception);

            return [];
        }
    }

    /**
     * @param  class-string<FormRequest>  $requestClass
     * @return array<string, string>
     */
    public static function attributes(string $requestClass, ?string $routeName = null): array
    {
        try {
            return self::make($requestClass, $routeName)->attributes();
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * @param  class-string<FormRequest>  $requestClass
     */
    private static function make(string $requestClass, ?string $routeName): FormRequest
    {
        /** @var FormRequest $request */
        $request = $requestClass::createFrom(Request::create('/introspection', 'POST'));
        $request->setContainer(app());
        $request->setUserResolver(fn () => auth()->user());

        if ($routeName !== null) {
            $route = (new Route(['POST'], 'introspection', fn () => null))->name($routeName);
            $route->bind($request);
            $request->setRouteResolver(fn () => $route);
        }

        return $request;
    }
}
