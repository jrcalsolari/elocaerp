<?php

namespace App\Construtor\Codegen;

use App\Support\Runtime\LambdaRuntime;
use Aws\Credentials\CredentialProvider;
use Aws\Signature\SignatureV4;
use GuzzleHttp\Client;
use GuzzleHttp\Psr7\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use Throwable;

/**
 * Compila o TSX do Construtor. No Lambda a função web não tem Node,
 * então o esbuild roda na função construtorCompile.
 */
class ConstrutorCompileClient
{
    /**
     * @param  array<string, string>  $files
     * @return array{success: bool, bundle: ?string, errors: list<string>}
     */
    public function bundle(array $files, string $entry): array
    {
        try {
            $relative = $this->relativize($files);
        } catch (\InvalidArgumentException $exception) {
            return $this->failure($exception->getMessage());
        }

        if ($relative === []) {
            return $this->failure('Nenhum arquivo para compilar.');
        }

        if (LambdaRuntime::isLambda()) {
            if (! LambdaRuntime::hasCompileFunction()) {
                return $this->failure(LambdaRuntime::compilationUnavailableMessage());
            }

            return $this->invoke((string) config('construtor.compile_function'), $relative, $entry);
        }

        return $this->local($relative, $entry);
    }

    /**
     * @param  array<string, string>  $files
     * @return array<string, string>
     */
    private function relativize(array $files): array
    {
        $relative = [];

        foreach ($files as $path => $content) {
            if (! is_string($path) || ! is_string($content) || str_contains($path, '..') || str_starts_with($path, '/') || str_contains($path, '\\')) {
                throw new \InvalidArgumentException('Caminho de arquivo inválido.');
            }

            $name = preg_replace('#^pages/[^/]+/#', '', $path) ?? basename($path);

            if (! is_string($name) || $name === '' || str_contains($name, '..')) {
                throw new \InvalidArgumentException('Caminho de arquivo inválido.');
            }

            $relative[$name] = $content;
        }

        return $relative;
    }

    /**
     * @param  array<string, string>  $files
     * @return array{success: bool, bundle: ?string, errors: list<string>}
     */
    private function invoke(string $function, array $files, string $entry): array
    {
        $region = getenv('AWS_REGION') ?: getenv('AWS_DEFAULT_REGION') ?: 'sa-east-1';

        try {
            $body = json_encode([
                'files' => $files,
                'entry' => $entry,
            ], JSON_THROW_ON_ERROR);

            $request = new Request(
                'POST',
                $this->invokeUrl($region, $function),
                [
                    'Content-Type' => 'application/json',
                    'X-Amz-Invocation-Type' => 'RequestResponse',
                ],
                $body,
            );

            $credentials = CredentialProvider::defaultProvider()()->wait();
            $signed = (new SignatureV4('lambda', $region))->signRequest($request, $credentials);

            $response = (new Client([
                'timeout' => 20,
                'connect_timeout' => 3,
                'http_errors' => false,
            ]))->send($signed);
        } catch (Throwable $exception) {
            return $this->failure(LambdaRuntime::COMPILE_INFRA_PREFIX.'não foi possível chamar a função de compilação ('.$exception->getMessage().').');
        }

        $payload = json_decode((string) $response->getBody(), true);
        $functionError = $response->getHeaderLine('X-Amz-Function-Error');

        if ($response->getStatusCode() >= 400) {
            return $this->failure(LambdaRuntime::COMPILE_INFRA_PREFIX.'a função de compilação respondeu '.$response->getStatusCode().'.');
        }

        if (! is_array($payload)) {
            return $this->failure(LambdaRuntime::COMPILE_INFRA_PREFIX.'a função de compilação não retornou um resultado válido.');
        }

        $errors = is_array($payload['errors'] ?? null) ? array_values(array_filter($payload['errors'], 'is_string')) : [];

        if ($functionError !== '' && $errors === []) {
            $reason = is_string($payload['errorMessage'] ?? null) ? $payload['errorMessage'] : $functionError;

            return $this->failure(LambdaRuntime::COMPILE_INFRA_PREFIX.'a função de compilação falhou ('.$reason.').');
        }

        if ($functionError !== '' || ($payload['valid'] ?? false) !== true) {
            return $this->failure($errors[0] ?? 'Falha na compilação.', $errors);
        }

        $bundle = $payload['bundle'] ?? null;

        return [
            'success' => true,
            'bundle' => is_string($bundle) ? $bundle : null,
            'errors' => [],
        ];
    }

    /**
     * O serviço Lambda do AWS SDK não entra no pacote PHP: com a layer do Bref
     * ele ultrapassa 250 MB. A VPC só alcança a AWS por IPv6, então o host
     * dualstack segue AWS_USE_DUALSTACK_ENDPOINT.
     */
    private function invokeUrl(string $region, string $function): string
    {
        if (! preg_match('/^[a-z0-9-]+$/', $region) || ! preg_match('/^[A-Za-z0-9:_-]+$/', $function)) {
            throw new \InvalidArgumentException('Função de compilação inválida.');
        }

        $dualstack = filter_var(getenv('AWS_USE_DUALSTACK_ENDPOINT') ?: '', FILTER_VALIDATE_BOOLEAN);
        $host = $dualstack
            ? "lambda.{$region}.api.aws"
            : "lambda.{$region}.amazonaws.com";

        return 'https://'.$host.'/2015-03-31/functions/'.rawurlencode($function).'/invocations';
    }

    /**
     * @param  array<string, string>  $files
     * @return array{success: bool, bundle: ?string, errors: list<string>}
     */
    private function local(array $files, string $entry): array
    {
        $script = base_path('scripts/construtor-preview-bundle.mjs');

        if (! file_exists($script)) {
            return $this->failure('Script de bundle do preview não encontrado.');
        }

        $tempDir = storage_path('app/construtor-compile/'.Str::uuid());
        File::ensureDirectoryExists($tempDir);

        try {
            foreach ($files as $name => $content) {
                $target = $tempDir.'/'.$name;
                File::ensureDirectoryExists(dirname($target));
                File::put($target, $content);
            }

            $result = Process::timeout(60)->run([
                'node',
                $script,
                $tempDir,
                $entry,
            ]);

            if ($result->successful()) {
                return [
                    'success' => true,
                    'bundle' => trim($result->output()),
                    'errors' => [],
                ];
            }

            $error = trim($result->errorOutput()) ?: trim($result->output());

            return $this->failure($error !== '' ? $error : 'Falha na compilação.');
        } finally {
            File::deleteDirectory($tempDir);
        }
    }

    /**
     * @param  list<string>  $errors
     * @return array{success: bool, bundle: ?string, errors: list<string>}
     */
    private function failure(string $message, array $errors = []): array
    {
        return [
            'success' => false,
            'bundle' => null,
            'errors' => $errors !== [] ? $errors : [$message],
        ];
    }
}
