<x-mail::message>
# {{ $mailTitle }}

{{ $mailBody }}

@if ($actionUrl)
<x-mail::button :url="$actionUrl">
Abrir central de agentes
</x-mail::button>
@endif

</x-mail::message>