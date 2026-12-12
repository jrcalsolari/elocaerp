<?php

use App\Jobs\Activation\ProcessActivationFileJob;
use App\Models\ActivationProject;
use App\Models\Branch;
use App\Models\Product;
use App\Services\Activation\ActivationArchiveIngestService;
use App\Services\Activation\ActivationFilePipelineService;
use App\Services\Attachment\AttachmentService;
use App\Services\Fiscal\CertificateA1Service;
use App\Services\Organization\CompanyFaviconService;
use App\Services\Organization\CompanyLogoService;
use App\Support\Storage\UserFileStorage;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

test('anexo de produto grava no disco s3 configurado', function () {
    withTenant(function () {
        config(['filesystems.uploads_disk' => 's3']);
        Storage::fake('s3');

        $product = Product::query()->firstOrFail();
        $stored = app(AttachmentService::class)->storeMany(
            $product,
            [UploadedFile::fake()->image('foto.jpg')],
            'photos',
        );

        expect($stored)->toHaveCount(1)
            ->and($stored->first()->disk)->toBe('s3');
        Storage::disk('s3')->assertExists($stored->first()->path);
    });
});

test('logotipo e favicon da empresa gravam no disco s3 e a url continua no tenant', function () {
    withTenant(function () {
        config(['filesystems.uploads_disk' => 's3']);
        Storage::fake('s3');

        $logo = app(CompanyLogoService::class);
        $logo->store(UploadedFile::fake()->image('logo.png', 80, 40));

        expect($logo->url())->toContain('/tenancy/assets/branding/logo.png')
            ->and($logo->inlineDataUri())->toStartWith('data:image/png;base64,');
        Storage::disk('s3')->assertExists('branding/logo.png');

        app(CompanyFaviconService::class)->store(UploadedFile::fake()->image('favicon.png', 32, 32));
        Storage::disk('s3')->assertExists('branding/favicon.png');

        $logo->remove();
        Storage::disk('s3')->assertMissing('branding/logo.png');
    });
});

test('leitura de arquivo antigo no disco public continua funcionando com uploads no s3', function () {
    config(['filesystems.uploads_disk' => 's3']);
    Storage::fake('s3');
    Storage::fake('public');
    Storage::disk('public')->put('branding/logo.png', 'legado');

    expect(UserFileStorage::get('branding/logo.png'))->toBe('legado');
});

test('xml e zip de ativação ficam no disco s3 e o zip abre sem path local', function () {
    withTenant(function () {
        config(['filesystems.uploads_disk' => 's3']);
        Storage::fake('s3');
        Queue::fake([ProcessActivationFileJob::class]);

        $project = ActivationProject::query()->create([
            'name' => 'Uploads S3',
            'status' => 'collecting',
        ]);

        $file = app(ActivationFilePipelineService::class)->ingestFromContents(
            $project,
            'nota.xml',
            '<nfe/>',
        );

        Storage::disk('s3')->assertExists($file->storage_path);
        expect(UserFileStorage::get($file->storage_path))->toBe('<nfe/>');

        $temp = tempnam(sys_get_temp_dir(), 'activation-zip-');
        $zip = new ZipArchive;
        $zip->open($temp, ZipArchive::OVERWRITE);
        $zip->addFromString('lote.xml', '<lote/>');
        $zip->close();

        $archivePath = 'activation/'.$project->id.'/archives/lote.zip';
        UserFileStorage::put($archivePath, (string) file_get_contents($temp));
        @unlink($temp);

        $queued = app(ActivationArchiveIngestService::class)->ingestZipArchive($project, $archivePath);

        expect($queued)->toBe(1);
        Queue::assertPushed(ProcessActivationFileJob::class);
    });
});

test('certificado A1 grava no disco s3', function () {
    withTenant(function () {
        config(['filesystems.uploads_disk' => 's3']);
        Storage::fake('s3');

        $branch = Branch::query()->create([
            'name' => 'Filial S3',
            'active' => true,
        ]);
        $password = 'senha-do-certificado-s3';

        app(CertificateA1Service::class)->store($branch, uploadsPfx($password), $password);

        Storage::disk('s3')->assertExists("certs/{$branch->id}.pfx");
        expect(app(CertificateA1Service::class)->hasCertificate($branch->fresh()))->toBeTrue();
    });
});

test('fila sqs entrega uma mensagem no elasticmq', function () {
    $endpoint = config('queue.connections.sqs.endpoint');

    if (! is_string($endpoint) || $endpoint === '') {
        test()->markTestSkipped('SQS_ENDPOINT ausente.');
    }

    try {
        $connection = Queue::connection('sqs');
        $connection->pushRaw('{"smoke":"user-uploads"}', 'default');
        $job = $connection->pop('default');
    } catch (Throwable $exception) {
        test()->markTestSkipped('ElasticMQ indisponível: '.$exception->getMessage());
    }

    expect($job)->not->toBeNull();
    $job->delete();
});

function uploadsPfx(string $password): UploadedFile
{
    $key = openssl_pkey_new([
        'private_key_bits' => 2048,
        'private_key_type' => OPENSSL_KEYTYPE_RSA,
    ]);

    expect($key)->not->toBeFalse();

    $certificate = openssl_csr_sign(
        openssl_csr_new(['commonName' => 'Filial S3', 'countryName' => 'BR'], $key, ['digest_alg' => 'sha256']),
        null,
        $key,
        365,
        ['digest_alg' => 'sha256'],
    );

    expect(openssl_pkcs12_export($certificate, $pfx, $key, $password))->toBeTrue();

    return UploadedFile::fake()->createWithContent('filial.pfx', $pfx);
}
