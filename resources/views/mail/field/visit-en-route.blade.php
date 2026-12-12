<x-mail::message>
# {{ $onSite ? 'O técnico chegou' : 'O técnico está a caminho' }}

Olá{{ $customerName !== '' ? ', '.$customerName : '' }}.

@if($onSite)
O responsável pela O.S. **{{ $serviceOrderNumber }}** já está no local do atendimento.
@else
O responsável pela O.S. **{{ $serviceOrderNumber }}** saiu para o atendimento e o deslocamento pode ser acompanhado no mapa.
@endif

@if($addressLabel)
Endereço: **{{ $addressLabel }}**
@endif

<x-mail::button :url="$trackingUrl">
Acompanhar em tempo real
</x-mail::button>

A página atualiza a posição do técnico automaticamente enquanto ele estiver a caminho.

{{ config('app.name') }}
</x-mail::message>
