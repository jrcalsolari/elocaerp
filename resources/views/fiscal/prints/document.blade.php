@extends('financial.prints.layout')

@php
    $typeLabel = match ($document->type->value ?? $document->type) {
        'nfse' => 'NFS-e',
        'nfe' => 'NF-e',
        'nfce' => 'NFC-e',
        default => 'Documento fiscal',
    };
@endphp

@section('title', $typeLabel . ' — ' . ($document->number ?? 'Autorizado'))

@section('content')
    <div class="sheet">
        <p class="muted">{{ strtoupper($typeLabel) }} — DOCUMENTO AUTORIZADO</p>
        <h1>{{ $document->number ?? '—' }}</h1>
        @if ($document->access_key)
            <p class="muted">Chave de acesso: {{ $document->access_key }}</p>
        @endif

        <div class="row">
            <span class="label">Parceiro</span>
            <span class="value">{{ $document->partner?->name ?? '—' }}</span>
        </div>
        <div class="row">
            <span class="label">Filial</span>
            <span class="value">{{ $document->branch?->name ?? '—' }}</span>
        </div>
        @if ($document->commercialDocument)
            <div class="row">
                <span class="label">Documento comercial</span>
                <span class="value">{{ $document->commercialDocument->number ?? '—' }}</span>
            </div>
        @endif
        <div class="row">
            <span class="label">Emissão</span>
            <span class="value">{{ $document->issue_date?->format('d/m/Y') ?? '—' }}</span>
        </div>
        @if ($document->authorized_at)
            <div class="row">
                <span class="label">Autorizado em</span>
                <span class="value">{{ $document->authorized_at->format('d/m/Y H:i') }}</span>
            </div>
        @endif
        @if ($document->protocol)
            <div class="row">
                <span class="label">Protocolo</span>
                <span class="value">{{ $document->protocol }}</span>
            </div>
        @endif

        @if ($document->items->isNotEmpty())
            <h2>Itens</h2>
            <table>
                <thead>
                    <tr>
                        <th>Descrição</th>
                        <th>Qtd.</th>
                        <th>Valor</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($document->items as $item)
                        <tr>
                            <td>{{ $item->description ?? '—' }}</td>
                            <td>{{ $item->quantity ?? '—' }}</td>
                            <td>R$ {{ number_format((float) ($item->total ?? $item->unit_price ?? 0), 2, ',', '.') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        <div class="row" style="margin-top: 24px;">
            <span class="label">Subtotal</span>
            <span class="value">R$ {{ number_format((float) ($document->subtotal ?? 0), 2, ',', '.') }}</span>
        </div>
        <div class="row">
            <span class="label">Impostos</span>
            <span class="value">R$ {{ number_format((float) ($document->tax_total ?? 0), 2, ',', '.') }}</span>
        </div>
        <p class="total">Total: R$ {{ number_format((float) $document->total, 2, ',', '.') }}</p>
    </div>
@endsection
