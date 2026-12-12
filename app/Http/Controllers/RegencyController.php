<?php

namespace App\Http\Controllers;

use App\Models\Regency;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class RegencyController extends Controller
{
    /**
     * The cities of one province for the province to city selects of every form.
     */
    public function index(Request $request): JsonResponse
    {
        $provinceId = $this->textInput($request, 'province_id');
        if (! $provinceId) {
            return new JsonResponse([]);
        }

        $regencies = Regency::where('province_id', $provinceId)
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(function ($regency) {
                return [
                    'id' => $regency->id,
                    'name' => Str::title(strtolower($regency->name)),
                ];
            });

        return new JsonResponse($regencies);
    }
}
