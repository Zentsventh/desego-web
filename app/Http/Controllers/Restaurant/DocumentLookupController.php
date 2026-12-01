<?php

namespace App\Http\Controllers\Restaurant;

use App\Http\Controllers\Controller;
use App\Services\Compartido\IdentidadService;
use App\Services\DocumentLookupService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DocumentLookupController extends Controller
{
    public function show(Request $request, DocumentLookupService $documents, IdentidadService $identidad): JsonResponse
    {
        abort_if($identidad->actor($request) === null, 401, 'Debes iniciar sesión para consultar documentos.');

        $validated = $request->validate([
            'type' => 'required|in:DNI,RUC',
            'number' => $request->input('type') === 'DNI' ? 'required|digits:8' : 'required|digits:11',
        ]);

        return response()->json($documents->lookup($validated['type'], $validated['number']))->header('Cache-Control', 'no-store');
    }
}
