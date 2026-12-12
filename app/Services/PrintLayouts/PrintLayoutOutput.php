<?php

namespace App\Services\PrintLayouts;

use App\Models\PrintLayout;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Response;

final class PrintLayoutOutput
{
    /**
     * @param  array<string, mixed>  $data
     */
    public static function respond(
        PrintLayout $layout,
        array $data,
        PrintLayoutHtmlRenderer $htmlRenderer,
        PrintLayoutPdfRenderer $pdfRenderer,
        ?string $filename = null,
        bool $showPrintButton = true,
    ): View|Response {
        if (request()->query('format') === 'pdf') {
            $name = $filename ?? (str($layout->name)->slug('_')->toString().'.pdf');

            return $pdfRenderer->toResponse($layout, $data, $name);
        }

        return $htmlRenderer->view(
            $layout,
            $data,
            $showPrintButton && ! request()->boolean('embed'),
        );
    }
}
