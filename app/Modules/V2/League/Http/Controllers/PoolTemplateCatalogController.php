<?php

namespace App\Modules\V2\League\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Kernel\Contracts\LeaguePoolPages;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PoolTemplateCatalogController extends Controller
{
    public function index(Request $request, LeaguePoolPages $leaguePoolPages): Response
    {
        return Inertia::render('pool-templates/Index', $leaguePoolPages->templateCatalogPageProps(
            $request->user()?->can('manage-pool-templates') ?? false,
        ));
    }

    public function preview(string $slug, LeaguePoolPages $leaguePoolPages): JsonResponse
    {
        $preview = $leaguePoolPages->templateCatalogPreview($slug);
        abort_if($preview === null, 404);

        return response()->json($preview);
    }
}
