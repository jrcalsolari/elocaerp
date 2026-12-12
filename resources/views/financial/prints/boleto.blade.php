@extends('financial.prints.layout')

@section('title', 'Boletos bancários')

@section('content')
    @foreach ($titles as $title)
        <div class="sheet" style="margin-bottom: 32px; page-break-after: always;">
            <p class="muted">BOLETO BANCÁRIO</p>
            <h1>{{ $title->description }}</h1>
            <p class="muted">Beneficiário: Gestão Hub · Vencimento {{ $title->due_date?->format('d/m/Y') }}</p>

            <div class="row">
                <span class="label">Pagador</span>
                <span class="value">{{ $title->partner?->name ?? '—' }}</span>
            </div>
            <div class="row">
                <span class="label">Nosso número</span>
                <span class="value">{{ strtoupper(substr($title->uuid, 0, 12)) }}</span>
            </div>
            <div class="row">
                <span class="label">Valor do documento</span>
                <span class="value">R$ {{ number_format((float) $title->amount, 2, ',', '.') }}</span>
            </div>

            <p class="muted" style="margin-top:24px;">Documento para conferência. Integração bancária completa em fase posterior.</p>
        </div>
    @endforeach
@endsection
