<?php

use App\Jobs\Activation\ProcessActivationFileJob;
use App\Jobs\Activation\ProcessActivationZipArchiveJob;
use App\Models\ActivationFile;
use App\Models\Tenant;
use App\Services\Activation\ActivationProjectService;
use App\Support\Http\LambdaPayload;
use App\Support\Storage\TemporaryObjectTransfer;
use App\Support\Storage\UserFileStorage;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

test('resposta abaixo do limite do lambda volta no corpo', function () {
    $response = app(LambdaPayload::class)->fromContents('abc', 'nota.txt', 'text/plain');

    expect($response->getStatusCode())->toBe(200)
        ->and($response->getContent())->toBe('abc')
        ->and($response->headers->get('Content-Disposition'))->toContain('nota.txt');
});

test('limite padrão cabe nos 6 MB do Lambda depois do base64', function () {
    $encodedBytes = (int) ceil(LambdaPayload::limit() / 3) * 4;

    expect($encodedBytes)->toBeLessThan(6 * 1024 * 1024);
});

test('envio multipart acima do limite do lambda é recusado', function () {
    config(['filesystems.lambda_payload_limit' => 1]);

    withTenant(function () {
        Queue::fake();

        $project = app(ActivationProjectService::class)->create(['name' => 'Limite'], auth()->id());
        $xml = file_get_contents(base_path('tests/fixtures/nfe/purchase-gedore-173451.xml'));

        $response = $this->post(
            route('platform.activation.files.store', $project),
            [
                'xml_files' => [
                    UploadedFile::fake()->createWithContent('nota.xml', $xml, 'application/xml'),
                ],
                'upload_batch_size' => 1,
            ],
            ['Accept' => 'application/json'],
        );

        $response->assertStatus(422);
        Queue::assertNothingPushed();
    });
});

test('chave temporária de outro tenant é recusada', function () {
    withTenant(function () {
        $project = app(ActivationProjectService::class)->create(['name' => 'Isolamento'], auth()->id());

        $response = $this->postJson(route('platform.activation.files.store', $project), [
            'temporary_uploads' => [[
                'key' => 'outro-tenant/incoming/00000000-0000-4000-8000-000000000001/nota.xml',
                'name' => 'nota.xml',
            ]],
        ]);

        $response->assertStatus(422);
    });
});

test('upload pré-assinado copia do bucket temporário para o oficial e o relatório grande volta como url', function () {
    $endpoint = (string) config('filesystems.disks.s3_temporary.endpoint');

    if ($endpoint === '') {
        test()->markTestSkipped('AWS_ENDPOINT ausente.');
    }

    config(['filesystems.temporary_url' => $endpoint]);

    withTenant(function () {
        Queue::fake();

        $transfer = app(TemporaryObjectTransfer::class);
        $signed = $transfer->presignUpload('nota.xml', 'application/xml');
        $xml = '<nfe>temporaria</nfe>';

        $put = Http::withHeaders($signed['headers'])
            ->withBody($xml, $signed['headers']['Content-Type'])
            ->put($signed['url']);

        expect($put->status())->toBe(200);

        $project = app(ActivationProjectService::class)->create(['name' => 'Presign'], auth()->id());

        $response = $this->postJson(route('platform.activation.files.store', $project), [
            'temporary_uploads' => [[
                'key' => $signed['key'],
                'name' => 'nota.xml',
            ]],
        ]);

        $response->assertOk()->assertJson(['queued' => 1]);
        Queue::assertPushed(ProcessActivationFileJob::class, 1);
        Queue::assertNotPushed(ProcessActivationZipArchiveJob::class);

        if (! tenancy()->initialized) {
            tenancy()->initialize(Tenant::query()->findOrFail('demo'));
        }

        $stored = UserFileStorage::get(
            (string) ActivationFile::query()->where('activation_project_id', $project->id)->value('storage_path'),
        );

        expect($stored)->toBe($xml);
        expect(Storage::disk('s3_temporary')->exists($signed['key']))->toBeFalse();

        config(['filesystems.lambda_payload_limit' => 8]);
        request()->headers->set('Accept', 'application/json');
        request()->headers->set('X-Requested-With', 'XMLHttpRequest');

        $download = app(LambdaPayload::class)->fromContents('relatorio-grande', 'relatorio.csv', 'text/csv');
        $payload = json_decode($download->getContent(), true);

        expect($download->getStatusCode())->toBe(200)
            ->and($payload['url'] ?? null)->toBeString()
            ->and($payload['filename'] ?? null)->toBe('relatorio.csv');

        $fetched = Http::get($payload['url']);

        expect($fetched->successful())->toBeTrue($fetched->body())
            ->and($fetched->body())->toBe('relatorio-grande');
    });
})->skip(fn () => getenv('AWS_ENDPOINT') === false || getenv('AWS_ENDPOINT') === '', 'AWS_ENDPOINT ausente.');
