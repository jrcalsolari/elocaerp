<?php

namespace App\Http\Controllers;

use App\Models\Attachment;
use App\Models\CommercialDocument;
use App\Models\FinancialTitle;
use App\Models\Partner;
use App\Models\Product;
use App\Services\Attachment\AttachmentService;
use App\Support\Http\LambdaPayload;
use App\Support\Storage\TemporaryObjectTransfer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpFoundation\Response;

class AttachmentController extends Controller
{
    public function download(Attachment $attachment, AttachmentService $service): Response
    {
        $this->authorize('view', $attachment);

        return $service->downloadResponse($attachment);
    }

    public function storeProduct(Request $request, Product $product, AttachmentService $service): RedirectResponse
    {
        $this->authorize('update', $product);

        return $this->storeFor($request, $product, $service, 'photos');
    }

    public function storePartner(Request $request, Partner $partner, AttachmentService $service): RedirectResponse
    {
        $this->authorize('update', $partner);

        return $this->storeFor($request, $partner, $service);
    }

    public function storeCommercialDocument(Request $request, CommercialDocument $commercialDocument, AttachmentService $service): RedirectResponse
    {
        $this->authorize('update', $commercialDocument);

        return $this->storeFor($request, $commercialDocument, $service, 'documents');
    }

    public function storeFinancialTitle(Request $request, FinancialTitle $financialTitle, AttachmentService $service): RedirectResponse
    {
        $this->authorize('update', $financialTitle);

        return $this->storeFor($request, $financialTitle, $service);
    }

    public function update(Request $request, Attachment $attachment, AttachmentService $service): RedirectResponse
    {
        $this->authorize('update', $attachment);

        $validated = $request->validate([
            'filename' => ['required', 'string', 'max:255'],
        ]);

        $service->rename($attachment, $validated['filename']);

        return back()->with('success', 'Arquivo renomeado.');
    }

    public function destroy(Attachment $attachment, AttachmentService $service): RedirectResponse
    {
        $this->authorize('delete', $attachment);

        $service->destroy($attachment);

        return back()->with('success', 'Arquivo removido.');
    }

    private function storeFor(
        Request $request,
        Model $attachable,
        AttachmentService $service,
        string $defaultCollection = 'documents',
    ): RedirectResponse {
        $validated = $request->validate([
            'file' => ['nullable', 'file'],
            'files' => ['nullable', 'array', 'max:20'],
            'files.*' => ['file'],
            'collection' => ['nullable', 'string', 'in:photos,documents,default,opening'],
        ]);

        $collection = $validated['collection'] ?? $defaultCollection;

        if (is_array($request->input('temporary_uploads')) && $request->input('temporary_uploads') !== []) {
            $temporary = $request->validate([
                'temporary_uploads' => ['required', 'array', 'min:1', 'max:20'],
                'temporary_uploads.*.key' => ['required', 'string', 'max:500'],
                'temporary_uploads.*.name' => ['required', 'string', 'max:255'],
                'temporary_uploads.*.mime' => ['nullable', 'string', 'max:120'],
            ]);

            $service->storeTemporary(
                $attachable,
                $temporary['temporary_uploads'],
                $collection,
                app(TemporaryObjectTransfer::class),
            );

            return back()->with('success', count($temporary['temporary_uploads']) > 1 ? 'Arquivos enviados.' : 'Arquivo enviado.');
        }

        $fileRules = $this->fileRules($collection);

        $request->validate([
            'file' => ['nullable', ...$fileRules],
            'files' => ['nullable', 'array', 'max:20'],
            'files.*' => $fileRules,
        ]);

        $files = $this->uploadedFiles($request);

        foreach ($files as $file) {
            if (app(LambdaPayload::class)->exceeds((int) $file->getSize())) {
                return back()->withErrors([
                    'files' => 'Este arquivo passa do limite de 6 MB da aplicação. Envie pela URL pré-assinada.',
                ]);
            }
        }

        if ($files === []) {
            return back()->withErrors(['files' => 'Selecione ao menos um arquivo.']);
        }

        $service->storeMany($attachable, $files, $collection);

        return back()->with('success', count($files) > 1 ? 'Arquivos enviados.' : 'Arquivo enviado.');
    }

    /**
     * @return list<string>
     */
    private function fileRules(string $collection): array
    {
        if ($collection === 'photos') {
            return ['file', 'max:5120', 'mimes:jpg,jpeg,png,webp,gif'];
        }

        return ['file', 'max:10240', 'mimes:jpg,jpeg,png,webp,gif,pdf,doc,docx,xls,xlsx,csv,txt'];
    }

    /**
     * @return list<UploadedFile>
     */
    private function uploadedFiles(Request $request): array
    {
        $files = [];

        if ($request->hasFile('file')) {
            $files[] = $request->file('file');
        }

        foreach ((array) $request->file('files', []) as $file) {
            if ($file instanceof UploadedFile) {
                $files[] = $file;
            }
        }

        return $files;
    }
}
