<?php

use App\Models\Branch;
use App\Models\User;
use App\Services\Fiscal\CertificateA1Service;
use App\Support\Authorization\TenantMemberAuthorizer;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

it('redirects guests to login when storing a branch certificate', function () {
    $this->post(route('branches.certificate.store', '00000000-0000-0000-0000-000000000000'))
        ->assertRedirect(route('login'));
});

it('rejects a branch certificate upload without the file and password', function () {
    actingAsTenantUser();

    $branch = Branch::query()->create([
        'name' => 'Filial sem certificado',
        'active' => true,
    ]);

    $this->post(route('branches.certificate.store', $branch), [])
        ->assertSessionHasErrors([
            'certificate' => 'Selecione o arquivo do certificado.',
            'certificate_password' => 'Informe a senha do certificado.',
        ]);
});

it('rejects a branch certificate that is not a pfx or p12 file', function () {
    actingAsTenantUser();

    $branch = Branch::query()->create([
        'name' => 'Filial arquivo inválido',
        'active' => true,
    ]);

    $this->post(route('branches.certificate.store', $branch), [
        'certificate' => UploadedFile::fake()->create('nota.txt', 8, 'text/plain'),
        'certificate_password' => 'secret',
    ])->assertSessionHasErrors([
        'certificate' => 'Envie um arquivo .pfx ou .p12.',
    ]);

    expect($branch->refresh()->certificate_path)->toBeNull();
});

it('rejects a branch certificate when the password does not open the file', function () {
    actingAsTenantUser();
    Storage::fake('local');

    $branch = Branch::query()->create([
        'name' => 'Filial senha inválida',
        'active' => true,
    ]);

    $this->post(route('branches.certificate.store', $branch), [
        'certificate' => pfxUpload('senha-correta'),
        'certificate_password' => 'senha-errada',
    ])->assertSessionHasErrors([
        'certificate_password' => 'Senha do certificado inválida ou arquivo corrompido.',
    ]);

    expect($branch->refresh()->certificate_path)->toBeNull();
});

it('stores a branch certificate and shows it when the branch is edited again', function () {
    actingAsTenantUser();
    Storage::fake('local');

    $branch = Branch::query()->create([
        'name' => 'Filial com certificado',
        'active' => true,
    ]);
    $password = 'senha-do-certificado-a1-com-folga';

    $this->post(route('branches.certificate.store', $branch), [
        'certificate' => pfxUpload($password),
        'certificate_password' => $password,
    ])->assertRedirect(route('branches.index'))
        ->assertSessionHas('success', 'Certificado A1 configurado com sucesso.');

    $branch->refresh();

    expect($branch->certificate_path)->toBe("certs/{$branch->id}.pfx")
        ->and($branch->certificate_password)->toBe($password)
        ->and($branch->certificate_valid_until)->not->toBeNull();

    expect(Storage::disk('local')->exists($branch->certificate_path))->toBeTrue();

    $this->get(route('branches.index', [
        '_modal' => 'edit',
        '_record' => $branch->id,
    ]))->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Branches/Index')
            ->where('modalProps.certificateInfo.configured', true)
            ->missing('modalProps.certificateInfo.invalid'));
});

it('stores a legacy pkcs12 certificate that OpenSSL 3 cannot read directly', function () {
    actingAsTenantUser();
    Storage::fake('local');

    $branch = Branch::query()->create([
        'name' => 'Filial certificado legado',
        'active' => true,
    ]);
    $password = 'senha-legado';
    $legacy = legacyPfxContents($password);
    $parsed = [];

    expect(openssl_pkcs12_read($legacy, $parsed, $password))->toBeFalse();

    $this->post(route('branches.certificate.store', $branch), [
        'certificate' => UploadedFile::fake()->createWithContent('legado.pfx', $legacy),
        'certificate_password' => $password,
    ])->assertRedirect(route('branches.index'))
        ->assertSessionHas('success', 'Certificado A1 configurado com sucesso.');

    $branch->refresh();

    expect($branch->certificate_password)->toBe($password)
        ->and(Storage::disk('local')->exists($branch->certificate_path))->toBeTrue();

    $stored = Storage::disk('local')->get($branch->certificate_path);
    $readable = [];

    expect(openssl_pkcs12_read($stored, $readable, $password))->toBeTrue();
});

it('stores a branch certificate on the configured s3 uploads disk', function () {
    actingAsTenantUser();
    config(['filesystems.uploads_disk' => 's3']);

    $branch = Branch::query()->create([
        'name' => 'Filial certificado s3',
        'active' => true,
    ]);
    $password = 'senha-do-certificado-a1-com-folga';

    withTenant(function () use ($branch, $password) {
        Storage::fake('s3');

        app(CertificateA1Service::class)->store($branch, pfxUpload($password), $password);

        $branch->refresh();

        Storage::disk('s3')->assertExists($branch->certificate_path);
        expect(app(CertificateA1Service::class)->hasCertificate($branch))->toBeTrue();
    });
});

it('forbids storing a branch certificate without the certificate permission', function () {
    $user = User::query()->where('email', 'operador@gestaohub.test')->first();

    expect($user)->not->toBeNull()
        ->and($user->is_master)->toBeFalse();

    actingAsTenantUser($user);
    $user->syncRoles([]);
    TenantMemberAuthorizer::ensureMember($user)->syncPermissions(['branches.update']);

    $branch = Branch::query()->create([
        'name' => 'Filial sem permissão',
        'active' => true,
    ]);

    $this->post(route('branches.certificate.store', $branch), [])
        ->assertForbidden();
});

function pfxUpload(string $password): UploadedFile
{
    $key = openssl_pkey_new([
        'private_key_bits' => 2048,
        'private_key_type' => OPENSSL_KEYTYPE_RSA,
    ]);

    expect($key)->not->toBeFalse();

    $certificate = openssl_csr_sign(
        openssl_csr_new(['commonName' => 'Filial Teste', 'countryName' => 'BR'], $key, ['digest_alg' => 'sha256']),
        null,
        $key,
        365,
        ['digest_alg' => 'sha256'],
    );

    expect(openssl_pkcs12_export($certificate, $pfx, $key, $password))->toBeTrue();

    return UploadedFile::fake()->createWithContent('filial.pfx', $pfx);
}

function legacyPfxContents(string $password): string
{
    $key = openssl_pkey_new([
        'private_key_bits' => 2048,
        'private_key_type' => OPENSSL_KEYTYPE_RSA,
    ]);

    expect($key)->not->toBeFalse();

    $certificate = openssl_csr_sign(
        openssl_csr_new(['commonName' => 'Filial Legado', 'countryName' => 'BR'], $key, ['digest_alg' => 'sha256']),
        null,
        $key,
        365,
        ['digest_alg' => 'sha256'],
    );

    $directory = sys_get_temp_dir().'/pfx-legacy-'.bin2hex(random_bytes(4));
    mkdir($directory, 0700, true);

    $keyPem = '';
    $certPem = '';
    expect(openssl_pkey_export($key, $keyPem))->toBeTrue()
        ->and(openssl_x509_export($certificate, $certPem))->toBeTrue();

    $keyPath = $directory.'/key.pem';
    $certPath = $directory.'/cert.pem';
    $passPath = $directory.'/pass';
    $outPath = $directory.'/legacy.pfx';
    file_put_contents($keyPath, $keyPem);
    file_put_contents($certPath, $certPem);
    file_put_contents($passPath, $password);
    chmod($passPath, 0600);

    try {
        $exported = Process::timeout(20)->run([
            'openssl', 'pkcs12', '-export', '-legacy',
            '-inkey', $keyPath,
            '-in', $certPath,
            '-out', $outPath,
            '-passout', 'file:'.$passPath,
        ]);

        expect($exported->successful())->toBeTrue()
            ->and(is_file($outPath))->toBeTrue();

        $contents = file_get_contents($outPath);

        expect($contents)->toBeString()->not->toBe('');

        return $contents;
    } finally {
        foreach ([$keyPath, $certPath, $passPath, $outPath] as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }

        @rmdir($directory);
    }
}
