<?php

namespace App\Observers;

use App\Support\Realtime\ListRecordBroadcaster;
use Illuminate\Database\Eloquent\Model;

class ListRecordObserver
{
    public function created(Model $model): void
    {
        ListRecordBroadcaster::broadcastCreated($model);
    }

    public function updated(Model $model): void
    {
        ListRecordBroadcaster::broadcastUpdated($model);
    }

    public function deleted(Model $model): void
    {
        ListRecordBroadcaster::broadcastRemoved($model);
    }

    public function restored(Model $model): void
    {
        ListRecordBroadcaster::broadcastCreated($model);
    }
}
