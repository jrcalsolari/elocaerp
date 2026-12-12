<?php

use Illuminate\Queue\SqsQueue;
use Illuminate\Support\Facades\Queue;

test('elasticmq recebe e devolve um job da fila default', function () {
    $endpoint = config('queue.connections.sqs.endpoint');

    if (! is_string($endpoint) || $endpoint === '') {
        test()->markTestSkipped('SQS_ENDPOINT não configurado.');
    }

    $queue = Queue::connection('sqs');

    expect($queue)->toBeInstanceOf(SqsQueue::class);

    try {
        $queue->pushRaw('{"smoke":"elasticmq"}');
        $job = $queue->pop();
    } catch (Throwable $exception) {
        if (str_contains($exception->getMessage(), 'Could not resolve host')
            || str_contains($exception->getMessage(), 'Connection refused')
            || str_contains($exception->getMessage(), 'cURL error')) {
            test()->markTestSkipped('ElasticMQ indisponível: '.$exception->getMessage());
        }

        throw $exception;
    }

    expect($job)->not->toBeNull();
    expect($job->getRawBody())->toContain('elasticmq');

    $job->delete();
});
