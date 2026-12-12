@extends('financial.prints.layout')

@section('title', 'Fatura — ' . ($title->description ?? 'Título'))

@section('content')
    <div class="sheet">
        <p class="muted">FATURA</p>
        <h1>{{ $title->description }}</h1>
        <p class="muted">Nº {{ strtoupper(substr($title->uuid, 0, 8)) }} · Vencimento {{ $title->due_date?->format('d/m/Y') }}</p>

        <h2>Cliente</h2>
        <p>{{ $title->partner?->name ?? '—' }}</p>

        @if ($title->commercialDocument)
            <h2>Documento comercial</h2>
            <p>{{ $title->commercialDocument->number ?? $title->commercialDocument->id }}</p>
        @endif

        <table>
            <thead>
                <tr>
                    <th>Descrição</th>
                    <th>Vencimento</th>
                    <th style="text-align:right;">Valor</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td>{{ $title->description }}</td>
                    <td>{{ $title->due_date?->format('d/m/Y') }}</td>
                    <td style="text-align:right;">R$ {{ number_format((float) $title->amount, 2, ',', '.') }}</td>
                </tr>
            </tbody>
        </table>

        <p class="total">Total: R$ {{ number_format((float) $title->amount, 2, ',', '.') }}</p>
    </div>
@endsection
