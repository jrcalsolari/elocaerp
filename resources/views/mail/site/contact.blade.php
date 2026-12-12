<x-mail::message>
# Novo contato pelo site

<x-mail::table>
| Campo | Valor |
|:--|:--|
| Nome | {{ $lead['name'] }} |
| E-mail | {{ $lead['email'] }} |
| Telefone | {{ $lead['phone'] ?? '—' }} |
| Empresa | {{ $lead['company'] ?? '—' }} |
| Segmento | {{ $segmentLabel ?? '—' }} |
</x-mail::table>

@if(! empty($lead['message']))
**Mensagem**

{{ $lead['message'] }}
@endif

{{ config('app.name') }}
</x-mail::message>
