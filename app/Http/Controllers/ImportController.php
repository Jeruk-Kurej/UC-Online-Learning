<?php

namespace App\Http\Controllers;

use App\Support\ImportProgress;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ImportController extends Controller
{
    public function progress(string $importId): JsonResponse
    {
        return new JsonResponse(ImportProgress::snapshot($importId));
    }

    public function checkActive(Request $request): JsonResponse
    {
        $session = $request->session();
        $importId = $session->get('active_import')
            ?: $session->get('importId')
            ?: $session->get('active_user_import_id');

        if ($importId) {
            return new JsonResponse(['importId' => $importId]);
        }

        return new JsonResponse(['importId' => null]);
    }

    public function clearActive(Request $request): JsonResponse
    {
        $request->session()->forget([
            'active_import',
            'importId',
            'active_user_import_id',
        ]);

        return new JsonResponse(['status' => 'cleared']);
    }
}
