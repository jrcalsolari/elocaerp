<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Etiquetas — {{ $label->name ?? 'Gestão Hub' }}</title>
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            padding: 0;
            font-family: ui-sans-serif, system-ui, -apple-system, sans-serif;
            color: #111827;
            background: #f3f4f6;
        }
        .no-print {
            max-width: {{ $layout['page_width_mm'] }}mm;
            margin: 16px auto;
            text-align: right;
        }
        .page {
            width: {{ $layout['page_width_mm'] }}mm;
            height: {{ $layout['page_height_mm'] }}mm;
            margin: 0 auto 16px;
            background: #fff;
            position: relative;
            page-break-after: always;
            box-shadow: 0 1px 3px rgba(0,0,0,.12);
        }
        .page:last-child { page-break-after: auto; margin-bottom: 0; }
        .grid {
            position: absolute;
            inset: 0;
            padding: {{ $layout['margin_top_mm'] }}mm {{ $layout['margin_right_mm'] }}mm {{ $layout['margin_bottom_mm'] }}mm {{ $layout['margin_left_mm'] }}mm;
            display: grid;
            grid-template-columns: repeat({{ $layout['columns'] }}, {{ $layout['label_width_mm'] }}mm);
            grid-auto-rows: {{ $layout['label_height_mm'] }}mm;
            column-gap: {{ $layout['gap_x_mm'] }}mm;
            row-gap: {{ $layout['gap_y_mm'] }}mm;
        }
        .cell {
            width: {{ $layout['label_width_mm'] }}mm;
            height: {{ $layout['label_height_mm'] }}mm;
            position: relative;
            overflow: hidden;
        }
        .cell.empty { border: 1px dashed #e5e7eb; }
        .element {
            position: absolute;
            overflow: hidden;
        }
        .element.text {
            display: flex;
            align-items: flex-start;
            word-break: break-word;
            line-height: 1.2;
        }
        .element.barcode {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
        }
        .element.barcode svg {
            display: block;
            width: auto;
            height: auto;
            max-width: 100%;
            max-height: calc(100% - 3mm);
        }
        .element.barcode .barcode-text {
            font-size: 7pt;
            margin-top: 1mm;
            text-align: center;
        }
        .element.qr {
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .element.qr svg {
            width: 100%;
            height: 100%;
        }
        .element.shape.line {
            border-top: 1px solid #9ca3af;
            height: 0 !important;
        }
        .element.shape.rect {
            border: 1px solid #9ca3af;
            background: transparent;
        }
        .element.image {
            display: flex;
            align-items: center;
            justify-content: center;
            background: #fff;
        }
        .element.image img {
            width: 100%;
            height: 100%;
        }
        .element.image .image-placeholder {
            width: 100%;
            height: 100%;
            border: 1px dashed #9ca3af;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #9ca3af;
            font-size: 8pt;
        }
        @page {
            size: {{ $layout['page_width_mm'] }}mm {{ $layout['page_height_mm'] }}mm;
            margin: 0;
        }
        @media print {
            body { background: #fff; }
            .no-print { display: none !important; }
            .page { box-shadow: none; margin: 0; }
            .cell.empty { border: none; }
        }
    </style>
</head>
<body>
    <div class="no-print">
        <button type="button" onclick="window.print()" style="padding:8px 16px;cursor:pointer;">Imprimir</button>
    </div>

    @foreach ($pages as $pageCells)
        <div class="page">
            <div class="grid">
                @foreach ($pageCells as $cell)
                    <div class="cell {{ $cell ? '' : 'empty' }}">
                        @if ($cell)
                            @foreach ($cell['elements'] as $element)
                                @php
                                    $style = $element['style'] ?? [];
                                    $fontSize = ($style['fontSize'] ?? 9).'pt';
                                    $fontWeight = $style['fontWeight'] ?? '400';
                                    $align = $style['align'] ?? 'left';
                                    $color = $style['color'] ?? '#111827';
                                @endphp
                                @if ($element['type'] === 'text')
                                    <div class="element text"
                                         style="left:{{ $element['x'] }}mm;top:{{ $element['y'] }}mm;width:{{ $element['w'] }}mm;height:{{ $element['h'] }}mm;font-size:{{ $fontSize }};font-weight:{{ $fontWeight }};text-align:{{ $align }};color:{{ $color }};">
                                        {{ $element['content'] }}
                                    </div>
                                @elseif ($element['type'] === 'barcode')
                                    <div class="element barcode"
                                         style="left:{{ $element['x'] }}mm;top:{{ $element['y'] }}mm;width:{{ $element['w'] }}mm;height:{{ $element['h'] }}mm;">
                                        @if (!empty($element['barcode_svg']))
                                            {!! $element['barcode_svg'] !!}
                                        @endif
                                        @if (!empty($element['show_text']) && !empty($element['content']))
                                            <div class="barcode-text">{{ $element['content'] }}</div>
                                        @endif
                                    </div>
                                @elseif ($element['type'] === 'qr')
                                    <div class="element qr"
                                         style="left:{{ $element['x'] }}mm;top:{{ $element['y'] }}mm;width:{{ $element['w'] }}mm;height:{{ $element['h'] }}mm;">
                                        @if (!empty($element['qr_svg']))
                                            {!! $element['qr_svg'] !!}
                                        @endif
                                    </div>
                                @elseif ($element['type'] === 'shape')
                                    <div class="element shape {{ $style['shape'] ?? 'line' }}"
                                         style="left:{{ $element['x'] }}mm;top:{{ $element['y'] }}mm;width:{{ $element['w'] }}mm;height:{{ $element['h'] }}mm;"></div>
                                @elseif ($element['type'] === 'image')
                                    @php
                                        $imageFit = $style['fit'] ?? 'contain';
                                    @endphp
                                    <div class="element image"
                                         style="left:{{ $element['x'] }}mm;top:{{ $element['y'] }}mm;width:{{ $element['w'] }}mm;height:{{ $element['h'] }}mm;">
                                        @if (!empty($element['image_url']))
                                            <img src="{{ $element['image_url'] }}" alt="" style="object-fit:{{ $imageFit }};">
                                        @else
                                            <div class="image-placeholder">Imagem</div>
                                        @endif
                                    </div>
                                @endif
                            @endforeach
                        @endif
                    </div>
                @endforeach
            </div>
        </div>
    @endforeach
</body>
</html>
