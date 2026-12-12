@extends('financial.prints.layout')

@section('title', 'Carnê de pagamentos')

@section('content')
    @foreach ($groups as $group)
        <div class="sheet" style="margin-bottom: 32px; page-break-after: always;">
            <p class="muted">CARNÊ DE PAGAMENTOS</p>
            <h1>{{ $group['label'] }}</h1>
            <p class="muted">{{ $group['partner'] ?? '—' }}</p>

            <table>
                <thead>
                    <tr>
                        <th>Parcela</th>
                        <th>Descrição</th>
                        <th>Vencimento</th>
                        <th style="text-align:right;">Valor</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($group['titles'] as $title)
                        <tr>
                            <td>{{ $title->installment }}/{{ $title->installments_total }}</td>
                            <td>{{ $title->description }}</td>
                            <td>{{ $title->due_date?->format('d/m/Y') }}</td>
                            <td style="text-align:right;">R$ {{ number_format((float) $title->amount, 2, ',', '.') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

            <p class="total">
                Total: R$ {{ number_format((float) collect($group['titles'])->sum('amount'), 2, ',', '.') }}
            </p>
        </div>
    @endforeach
@endsection
