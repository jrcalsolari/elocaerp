<?php

namespace App\Http\Controllers\Commercial;

use App\Enums\PrintDocumentType;
use App\Http\Controllers\Controller;
use App\Models\CommercialDocument;
use App\Services\PrintLayouts\Assemblers\CommercialAssembler;
use App\Services\PrintLayouts\PrintLayoutHtmlRenderer;
use App\Services\PrintLayouts\PrintLayoutOutput;
use App\Services\PrintLayouts\PrintLayoutPdfRenderer;
use App\Services\PrintLayouts\PrintLayoutService;
use Illuminate\Http\Response;
use Illuminate\View\View;

class CommercialDocumentPrintController extends Controller
{
    public function __construct(
        private readonly PrintLayoutService $printLayouts,
        private readonly PrintLayoutHtmlRenderer $renderer,
        private readonly PrintLayoutPdfRenderer $pdfRenderer,
        private readonly CommercialAssembler $assembler,
    ) {}

    public function print(CommercialDocument $commercialDocument): View|Response
    {
        $printType = PrintDocumentType::fromCommercialType($commercialDocument->type);

        if ($printType === null) {
            abort(404, 'Este tipo de documento não possui impressão configurada.');
        }

        $layout = $this->printLayouts->defaultFor($printType, request()->query('layout'));
        $data = $this->assembler->fromDocument($commercialDocument);

        return PrintLayoutOutput::respond($layout, $data, $this->renderer, $this->pdfRenderer);
    }
}
