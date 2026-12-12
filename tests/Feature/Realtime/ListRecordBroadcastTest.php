<?php

use App\Models\Inspection;
use App\Models\ReturnEntry;
use App\Models\Shipment;
use App\Support\Realtime\ListRecordBroadcaster;

test('mapeia entidades de envio e retorno para broadcast de listas', function () {
    $shipment = new Shipment;
    $return = new ReturnEntry;

    expect(ListRecordBroadcaster::entitiesFor($shipment))->toBe(['shipment'])
        ->and(ListRecordBroadcaster::entitiesFor($return))->toBe(['stock_return']);
});

test('vistoria mapeia entidade inspection', function () {
    expect(ListRecordBroadcaster::entitiesFor(new Inspection))->toBe(['inspection']);
});
