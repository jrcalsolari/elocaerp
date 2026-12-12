<?php

namespace App\Observers;

use App\Models\TicketDetail;
use App\Support\Realtime\ListRecordBroadcaster;

class TicketDetailListRecordObserver
{
    public function updated(TicketDetail $detail): void
    {
        ListRecordBroadcaster::broadcastTicketDetail($detail);
    }
}
