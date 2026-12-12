<x-mail::message>
# Orçamento {{ $quotation->number }}

Segue o resumo do orçamento preparado pela equipe de campo.

@foreach($quotation->items as $item)
- {{ $item->product?->name ?? $item->description }} · {{ $item->quantity }} × R$ {{ number_format((float) $item->unit_price, 2, ',', '.') }}
@endforeach

**Total:** R$ {{ number_format((float) ($quotation->total ?? $quotation->items->sum('total')), 2, ',', '.') }}

Entre em contato para aprovação.

{{ config('app.name') }}
</x-mail::message>
