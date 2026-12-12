<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Services\Fiscal\CertificateA1Service;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class BranchCertificateController extends Controller
{
    public function __construct(
        private readonly CertificateA1Service $certificateService,
    ) {}

    public function store(Request $request, Branch $branch): RedirectResponse
    {
        $this->authorize('fiscal.documents.certificate');

        $validated = $request->validate([
            'certificate' => ['required', 'file', 'extensions:pfx,p12', 'max:5120'],
            'certificate_password' => ['required', 'string', 'min:1', 'max:255'],
        ], [
            'certificate.required' => 'Selecione o arquivo do certificado.',
            'certificate.extensions' => 'Envie um arquivo .pfx ou .p12.',
            'certificate.max' => 'O certificado deve ter no máximo 5 MB.',
            'certificate_password.required' => 'Informe a senha do certificado.',
        ]);

        $this->certificateService->store(
            $branch,
            $validated['certificate'],
            $validated['certificate_password'],
        );

        return redirect()
            ->route('branches.index')
            ->with('success', 'Certificado A1 configurado com sucesso.');
    }

    public function destroy(Branch $branch): RedirectResponse
    {
        $this->authorize('fiscal.documents.certificate');

        $this->certificateService->remove($branch);

        return redirect()
            ->route('branches.index')
            ->with('success', 'Certificado A1 removido.');
    }
}
