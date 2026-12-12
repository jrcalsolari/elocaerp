<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? 'Impressão' }}</title>
    <style>
        * { box-sizing: border-box; }
        body {
            font-family: ui-sans-serif, system-ui, -apple-system, sans-serif;
            color: #111827;
            margin: 0;
            padding: 24px;
            font-size: 14px;
            line-height: 1.5;
            background: #e5e7eb;
        }
        .sheet {
            max-width: none;
            margin: 0 auto;
            background: transparent;
            padding: 0;
        }
        @if (! empty($page))
        @php
            $portrait = ($page['orientation'] ?? 'portrait') !== 'landscape';
            $pageWidthMm = $portrait ? (float) $page['widthMm'] : (float) $page['heightMm'];
        @endphp
        .sheet {
            width: {{ $pageWidthMm }}mm;
        }
        .sheet.is-paginated > .print-measure-source {
            display: none !important;
        }
        @if (! empty($clientPaginate) && ! empty($previewCss))
        {!! $previewCss !!}
        @endif
        @else
        .sheet {
            max-width: 800px;
            background: #fff;
            box-shadow: 0 1px 3px rgba(0,0,0,.1);
        }
        @endif
        @media print {
            body { padding: 0; background: #fff; margin: 0; }
            .sheet { border: none; max-width: none; box-shadow: none; width: 100%; margin: 0; padding: 0; }
            .no-print { display: none !important; }
            .sheet.is-paginated > .print-measure-source { display: none !important; }
        }
    </style>
</head>
<body>
    @if ($showPrintButton ?? true)
        <div class="no-print" style="max-width:800px;margin:0 auto 16px;text-align:right;">
            <button type="button" onclick="window.print()" style="padding:8px 16px;cursor:pointer;">Imprimir</button>
        </div>
    @endif
    <div class="sheet">
        {!! $html !!}
    </div>
    @if (! empty($clientPaginate) && ! empty($pagination))
        <script>
            (function () {
                var pagination = @json($pagination);

                function mmToPx(mm) {
                    return (mm * 96) / 25.4;
                }

                function pxToMm(px) {
                    return (px * 25.4) / 96;
                }

                function pagesFromPlan(pagination, blockEls) {
                    var pages = pagination.pages || [];
                    var layout = pagination.layout || {};
                    var repeatHeader = pagination.repeatHeader === true;

                    if (pages.length === 0) {
                        return [{
                            pageNumber: 1,
                            blockEls: blockEls,
                            showHeader: true,
                        }];
                    }

                    return pages.map(function (spec, index) {
                        var from = Number(spec.breakBeforeBlockIndex);
                        var nextFrom = index + 1 < pages.length
                            ? Number(pages[index + 1].breakBeforeBlockIndex)
                            : Number.MAX_SAFE_INTEGER;

                        var pageBlocks = blockEls.filter(function (el) {
                            var idx = parseInt(el.getAttribute('data-block-index') || '-1', 10);

                            return idx >= from && idx < nextFrom;
                        });

                        return {
                            pageNumber: Number(spec.pageNumber),
                            blockEls: pageBlocks,
                            showHeader: spec.showHeader !== false,
                        };
                    });
                }

                function measureBandMm(el) {
                    if (!el) {
                        return 0;
                    }

                    return pxToMm(el.offsetHeight);
                }

                function resolveLayoutBands(layout, headerEl, footerEl) {
                    var resolved = Object.assign({}, layout);
                    resolved.headerBandMm = Math.max(Number(layout.headerBandMm) || 0, measureBandMm(headerEl));
                    resolved.footerBandMm = Math.max(Number(layout.footerBandMm) || 0, measureBandMm(footerEl));

                    return resolved;
                }

                function bodyWindowMm(pageNumber, layout, repeatHeader) {
                    var headerBand = repeatHeader || pageNumber === 1 ? Number(layout.headerBandMm) : 0;

                    return Number(layout.pageHeightMm)
                        - Number(layout.marginTopMm)
                        - Number(layout.marginBottomMm)
                        - Number(layout.footerBandMm)
                        - headerBand;
                }

                function pagenumFormat(root) {
                    var pagenum = root?.querySelector('.print-pagenum');
                    return pagenum?.dataset?.format || '{pagina} / {paginas}';
                }

                function formatPagenum(format, current, total) {
                    return format
                        .replace(/\{pagina\}/g, String(current))
                        .replace(/\{paginas\}/g, String(total));
                }

                function updatePagenumElements(root, current, total) {
                    if (!root) {
                        return;
                    }

                    var format = pagenumFormat(root);
                    root.querySelectorAll('.print-page-current').forEach(function (el) {
                        el.textContent = String(current);
                    });
                    root.querySelectorAll('.print-page-total').forEach(function (el) {
                        el.textContent = String(total);
                    });

                    var pagenum = root.querySelector('.print-pagenum');
                    if (pagenum && !pagenum.querySelector('.print-page-current')) {
                        pagenum.textContent = formatPagenum(format, current, total);
                    }
                }

                function computePages(blockEls, layout, repeatHeader) {
                    return pagesFromPlan(pagination, blockEls);
                }

                function buildPreviewStack() {
                    var source = document.querySelector('.sheet > .print-doc');
                    var sheet = document.querySelector('.sheet');

                    if (!source || !sheet) {
                        return;
                    }

                    sheet.classList.remove('is-paginated');
                    document.querySelectorAll('.print-preview-stack').forEach(function (el) {
                        el.remove();
                    });

                    var layout = pagination.layout || {};
                    var repeatHeader = pagination.repeatHeader === true;
                    var header = source.querySelector('.print-header');
                    var body = source.querySelector('.print-body');
                    var screenFooter = source.querySelector('.print-footer--screen');

                    if (!header || !body || !screenFooter) {
                        return;
                    }

                    layout = resolveLayoutBands(layout, header, screenFooter);

                    var blockEls = Array.from(body.querySelectorAll('.pl-body-block'));
                    if (blockEls.length === 0) {
                        blockEls = Array.from(body.children).filter(function (n) {
                            return n.nodeType === 1;
                        });
                    }

                    var pages = computePages(blockEls, layout, repeatHeader);
                    var totalPages = pages.length;

                    var format = pagenumFormat(screenFooter);
                    var headerTemplate = header.innerHTML;
                    var footerTemplate = screenFooter.innerHTML;
                    var headerBand = source.querySelector('.pl-header-band');
                    var footerBand = source.querySelector('.pl-footer-band');
                    var docStyle = source.querySelector('style');
                    var stack = document.createElement('div');
                    stack.className = 'print-preview-stack';

                    pages.forEach(function (spec, index) {
                        var page = document.createElement('div');
                        page.className = 'print-doc';

                        if (docStyle) {
                            page.appendChild(docStyle.cloneNode(true));
                        }
                        if (headerBand) {
                            page.appendChild(headerBand.cloneNode(true));
                        }
                        if (footerBand) {
                            page.appendChild(footerBand.cloneNode(true));
                        }

                        var flow = document.createElement('div');
                        flow.className = 'print-page-flow';

                        if (spec.showHeader) {
                            var headerSlot = document.createElement('div');
                            headerSlot.className = 'print-header-slot';
                            headerSlot.style.height = Number(layout.headerBandMm) + 'mm';
                            headerSlot.innerHTML = '<div class="print-header">' + headerTemplate + '</div>';
                            flow.appendChild(headerSlot);
                        }

                        var bodySlot = document.createElement('div');
                        bodySlot.className = 'print-body-slot';
                        bodySlot.style.height = bodyWindowMm(spec.pageNumber, layout, repeatHeader) + 'mm';
                        var bodyInner = document.createElement('div');
                        bodyInner.className = 'print-body';
                        spec.blockEls.forEach(function (el) {
                            bodyInner.appendChild(el.cloneNode(true));
                        });
                        bodySlot.appendChild(bodyInner);
                        flow.appendChild(bodySlot);

                        var footerSlot = document.createElement('div');
                        footerSlot.className = 'print-footer-slot';
                        footerSlot.style.height = Number(layout.footerBandMm) + 'mm';
                        footerSlot.innerHTML = '<div class="print-footer">' + footerTemplate + '</div>';
                        updatePagenumElements(footerSlot, index + 1, totalPages);
                        var pagenum = footerSlot.querySelector('.print-pagenum');
                        if (pagenum) {
                            pagenum.textContent = formatPagenum(format, index + 1, totalPages);
                        }
                        flow.appendChild(footerSlot);

                        page.appendChild(flow);
                        stack.appendChild(page);
                    });

                    sheet.appendChild(stack);
                    sheet.classList.add('is-paginated');
                    source.classList.add('print-measure-source');
                }

                function refreshLayout() {
                    buildPreviewStack();
                }

                if (document.readyState === 'loading') {
                    document.addEventListener('DOMContentLoaded', refreshLayout);
                } else {
                    refreshLayout();
                }

                window.addEventListener('beforeprint', refreshLayout);
            })();
        </script>
    @endif
</body>
</html>
