<?php

declare(strict_types=1);

namespace App\Support\Activation;

use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Queue\Events\JobAttempted;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Events\Looping;

final class ActivationExecutionIsolator
{
    public function subscribe(Dispatcher $events): void
    {
        $events->listen(JobProcessing::class, static function (): void {
            ActivationExecution::suspendForNewExecution();
        });

        $events->listen(JobAttempted::class, static function (): void {
            ActivationExecution::resumeSuspendedExecution();
        });

        $events->listen(Looping::class, static function (): void {
            ActivationExecution::forceReset();
        });

        $events->listen(RequestHandled::class, static function (): void {
            ActivationExecution::forceReset();
        });
    }
}
