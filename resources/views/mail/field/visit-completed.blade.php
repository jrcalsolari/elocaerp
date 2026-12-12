<x-mail::message>
# Atendimento concluído

Olá{{ $visit->address?->partner?->name ? ', '.$visit->address->partner->name : '' }}.

Registramos a conclusão da visita vinculada à O.S. **{{ $visit->serviceOrder?->number ?? '—' }}**.

@if($trackingUrl)
<x-mail::button :url="$trackingUrl">
Acompanhar detalhes
</x-mail::button>
@endif

@if($ratingUrl)
Sua opinião é importante:

<x-mail::button :url="$ratingUrl">
Avaliar atendimento
</x-mail::button>
@endif

Obrigado,<br>
{{ config('app.name') }}
</x-mail::message>
