<?php

namespace App\Modules\V2\League\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\PoolTemplate\CopyPoolTemplateFromLeagueRequest;
use App\Http\Requests\PoolTemplate\ImportPoolTemplateCsvRequest;
use App\Http\Requests\PoolTemplate\UpdatePoolTemplatePublishedRequest;
use App\Kernel\Contracts\PoolTemplateOperations;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class PoolTemplateAdminController extends Controller
{
    public function show(PoolTemplateOperations $poolTemplates): Response
    {
        Gate::authorize('manage-pool-templates');

        return Inertia::render('pool-templates/Manage', $poolTemplates->managePageProps());
    }

    public function import(ImportPoolTemplateCsvRequest $request, PoolTemplateOperations $poolTemplates): RedirectResponse
    {
        return $this->respond($poolTemplates->importCsv(
            (string) $request->file('csv_file')->getRealPath(),
            $this->options($request->validated()),
        ));
    }

    public function copyFromLeague(CopyPoolTemplateFromLeagueRequest $request, PoolTemplateOperations $poolTemplates): RedirectResponse
    {
        return $this->respond($poolTemplates->copyFromLeague(
            $request->integer('league_id'),
            $this->options($request->validated()),
        ));
    }

    public function updatePublished(UpdatePoolTemplatePublishedRequest $request, int $template, PoolTemplateOperations $poolTemplates): RedirectResponse
    {
        return $this->respond($poolTemplates->setPublished($template, $request->boolean('is_published')));
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array{name: string, slug: string|null, version_group_id: int|null, replace: bool, publish: bool}
     */
    private function options(array $validated): array
    {
        return [
            'name' => (string) $validated['name'],
            'slug' => isset($validated['slug']) && $validated['slug'] !== '' ? (string) $validated['slug'] : null,
            'version_group_id' => isset($validated['version_group_id']) ? (int) $validated['version_group_id'] : null,
            'replace' => (bool) ($validated['replace'] ?? false),
            'publish' => (bool) ($validated['publish'] ?? true),
        ];
    }

    /**
     * @param  array{success?: string, errors?: array<string, string>}  $result
     */
    private function respond(array $result): RedirectResponse
    {
        if (isset($result['errors'])) {
            return back()->withErrors($result['errors']);
        }

        return back()->with('success', $result['success'] ?? 'Saved.');
    }
}
