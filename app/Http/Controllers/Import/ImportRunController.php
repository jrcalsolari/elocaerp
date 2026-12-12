<?php

namespace App\Http\Controllers\Import;

use App\Http\Controllers\Controller;
use App\Http\Requests\Import\ConfigureImportRunRequest;
use App\Http\Requests\Import\StoreImportRunRequest;
use App\Models\ImportRun;
use App\Services\Import\ImportReportService;
use App\Services\Import\ImportRunService;
use App\Support\Import\ImportableEntity;
use App\Support\Import\ImportableEntityRegistry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Assistente de importação das telas de cadastro. O arquivo já está no bucket temporário (upload
 * pré-assinado); aqui só chegam chaves e configurações, e o processamento vai para a fila.
 */
class ImportRunController extends Controller
{
    public function __construct(
        private readonly ImportRunService $imports,
        private readonly ImportableEntityRegistry $registry,
    ) {}

    public function store(StoreImportRunRequest $request, string $entity): RedirectResponse
    {
        $importable = $this->importable($request, $entity);
        $run = $this->imports->start($importable, $request->user(), $request->string('key')->toString(), $request->string('name')->toString());

        return $this->withRun($run);
    }

    public function refresh(Request $request, ImportRun $importRun): RedirectResponse
    {
        $this->ensureOwner($request, $importRun);

        return $this->withRun($importRun);
    }

    public function update(ConfigureImportRunRequest $request, ImportRun $importRun): RedirectResponse
    {
        $this->ensureOwner($request, $importRun);

        $run = $this->imports->configure(
            $importRun,
            $request->input('sheet'),
            $request->integer('header_row', 1),
            (array) $request->input('column_map', []),
            (array) $request->input('options', []),
        );

        return $this->withRun($run);
    }

    public function commit(Request $request, ImportRun $importRun): RedirectResponse
    {
        $this->ensureOwner($request, $importRun);

        return $this->withRun($this->imports->commit($importRun, $request->user()));
    }

    public function destroy(Request $request, ImportRun $importRun): RedirectResponse
    {
        $this->ensureOwner($request, $importRun);
        $this->imports->discard($importRun);

        return back();
    }

    public function errors(Request $request, ImportRun $importRun, ImportReportService $reports): Response
    {
        $this->ensureOwner($request, $importRun);

        return $reports->errors($importRun);
    }

    public function template(Request $request, string $entity, ImportReportService $reports): Response
    {
        return $reports->template($this->importable($request, $entity));
    }

    private function importable(Request $request, string $entity): ImportableEntity
    {
        abort_unless($this->registry->has($entity), 404);

        $importable = $this->registry->get($entity);
        abort_unless($this->imports->canImport($request->user(), $importable), 403, 'Sem permissão para importar '.mb_strtolower($importable->label()).'.');

        return $importable;
    }

    private function ensureOwner(Request $request, ImportRun $run): void
    {
        abort_unless($run->user_id === $request->user()?->getKey(), 404);
    }

    private function withRun(ImportRun $run): RedirectResponse
    {
        return back()->with('import_run', $this->imports->payload($run->refresh()));
    }
}
