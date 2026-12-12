<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Filesystem Disk
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default filesystem disk that should be used
    | by the framework. The "local" disk, as well as a variety of cloud
    | based disks are available to your application for file storage.
    |
    */

    'default' => env('FILESYSTEM_DISK', 'local'),

    /*
    | Disco dos arquivos enviados pelo usuário. No Sail aponta para o MinIO;
    | em produção, para o S3. Testes usam o disco local.
    */
    'uploads_disk' => env('UPLOADS_DISK', 's3'),

    /*
    | Bucket temporário. O browser envia o arquivo pela URL pré-assinada e o
    | backend copia para o disco oficial sem trazer os bytes para o Lambda.
    | Relatórios acima do limite de resposta também ficam aqui.
    */
    'temporary_disk' => env('TEMPORARY_DISK', 's3_temporary'),

    'temporary_url' => env('AWS_TEMPORARY_URL'),

    'temporary_url_minutes' => (int) env('TEMPORARY_URL_MINUTES', 15),

    /*
    | A invocação síncrona do Lambda recusa pedido e resposta acima de 6 MB.
    | Arquivo binário trafega em base64 (BREF_BINARY_RESPONSES), que cresce 4/3:
    | 4,4 MB viram 5,9 MB. Acima disso o arquivo vai pelo bucket temporário.
    */
    'lambda_payload_limit' => (int) env('LAMBDA_PAYLOAD_LIMIT', (int) (4.4 * 1024 * 1024)),

    'temporary_upload_max_bytes' => (int) env('TEMPORARY_UPLOAD_MAX_BYTES', 512000 * 1024),

    /*
    |--------------------------------------------------------------------------
    | Filesystem Disks
    |--------------------------------------------------------------------------
    |
    | Below you may configure as many filesystem disks as necessary, and you
    | may even configure multiple disks for the same driver. Examples for
    | most supported storage drivers are configured here for reference.
    |
    | Supported drivers: "local", "ftp", "sftp", "s3"
    |
    */

    'disks' => [

        'local' => [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            'serve' => true,
            'throw' => false,
            'report' => false,
        ],

        'public' => [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => rtrim(env('APP_URL', 'http://localhost'), '/').'/storage',
            'visibility' => 'public',
            'throw' => false,
            'report' => false,
        ],

        's3' => [
            'driver' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION'),
            'bucket' => env('AWS_BUCKET'),
            'url' => env('AWS_URL'),
            'endpoint' => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            'throw' => false,
            'report' => false,
        ],

        's3_temporary' => [
            'driver' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION'),
            'bucket' => env('AWS_TEMPORARY_BUCKET', 'locerp-tmp'),
            'endpoint' => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            'throw' => true,
            'report' => false,
        ],

        'construtor-schema' => [
            'driver' => env('CONSTRUTOR_SCHEMA_DISK_DRIVER', 'local'),
            'root' => storage_path('app/construtor-schema'),
            'throw' => false,
            'report' => false,
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Symbolic Links
    |--------------------------------------------------------------------------
    |
    | Here you may configure the symbolic links that will be created when the
    | `storage:link` Artisan command is executed. The array keys should be
    | the locations of the links and the values should be their targets.
    |
    */

    'links' => [
        public_path('storage') => storage_path('app/public'),
    ],

];
