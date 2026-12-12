@extends('reports.layout')

@section('title', $title)

@section('content')
        <h1>{{ $title }}</h1>
        <p class="muted">Gerado em {{ $generatedAt }}</p>

        @if (! empty($filters['date_from']) || ! empty($filters['date_to']))
            <p class="muted">
                Período:
                {{ $filters['date_from'] ? \Carbon\Carbon::parse($filters['date_from'])->format('d/m/Y') : '—' }}
                até
                {{ $filters['date_to'] ? \Carbon\Carbon::parse($filters['date_to'])->format('d/m/Y') : '—' }}
            </p>
        @endif

        @if (! empty($filters['birth_month']) && str_ends_with($result->reportId, '.aniversariantes'))
            <p class="muted">
                Mês:
                {{ \Carbon\Carbon::create(null, (int) $filters['birth_month'], 1)->locale('pt_BR')->translatedFormat('F') }}
            </p>
        @endif

        @if (($columnCount ?? 0) > 8)
            <p class="report-print-hint no-print">
                Muitas colunas na impressão: use o seletor <strong>Colunas</strong> para reduzir o layout ou exporte PDF (até {{ config('catalog_export.pdf_max_columns', 8) }} colunas).
            </p>
        @endif

        <div class="report-table-wrap">
            <table class="report-table">
                <thead>
                    <tr>
                        @foreach ($result->columns as $column)
                            <th>{{ $column['label'] }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @forelse ($result->rows as $row)
                        <tr>
                            @foreach ($result->columns as $column)
                                <td>{{ $row[$column['key']] ?? '—' }}</td>
                            @endforeach
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ max(1, count($result->columns)) }}">Nenhum registro encontrado.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if (! empty($result->totals))
            <div style="margin-top: 16px;">
                @foreach ($result->totals as $key => $value)
                    <div class="row">
                        <span class="label">{{ \App\Reports\Support\ReportTotalsLabels::label($key) }}</span>
                        <span class="value">{{ $value }}</span>
                    </div>
                @endforeach
            </div>
        @endif
@endsection
