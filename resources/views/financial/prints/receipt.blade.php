@extends('financial.prints.layout')

@section('title', 'Recibo — ' . ($title->description ?? 'Pagamento'))

@section('content')
    <div class="sheet">
        <p class="muted">RECIBO DE PAGAMENTO</p>
        <h1>R$ {{ number_format((float) $totalReceived, 2, ',', '.') }}</h1>
        <p class="muted">Total recebido em {{ $settlements->count() }} {{ $settlements->count() === 1 ? 'baixa' : 'baixas' }}</p>

        <h2>Recebemos de</h2>
        <p>{{ $title->partner?->name ?? '—' }}</p>

        <h2>Referente a</h2>
        <p>{{ $title->description ?? '—' }}</p>

        <div class="row">
            <span class="label">Título</span>
            <span class="value">#{{ strtoupper(substr($title->uuid, 0, 8)) }}</span>
        </div>
        <div class="row">
            <span class="label">Valor original</span>
            <span class="value">R$ {{ number_format((float) $title->amount, 2, ',', '.') }}</span>
        </div>
        @if ((float) $totalReceived < (float) $title->amount)
            <div class="row">
                <span class="label">Saldo em aberto</span>
                <span class="value">R$ {{ number_format(max(0, (float) $title->amount - (float) $totalReceived), 2, ',', '.') }}</span>
            </div>
        @endif

        <h2>Baixas registradas</h2>
        <table>
            <thead>
                <tr>
                    <th>Data</th>
                    <th>Valor</th>
                    <th>Forma</th>
                    <th>Conta</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($settlements as $settlement)
                    <tr>
                        <td>{{ $settlement->settled_at?->format('d/m/Y') ?? '—' }}</td>
                        <td>R$ {{ number_format((float) $settlement->amount, 2, ',', '.') }}</td>
                        <td>{{ $settlement->paymentMethod?->name ?? '—' }}</td>
                        <td>{{ $settlement->financialAccount?->name ?? '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <p class="total">Total recebido: R$ {{ number_format((float) $totalReceived, 2, ',', '.') }}</p>
    </div>
@endsection
