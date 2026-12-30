<?php

namespace App\Http\Controllers;

use App\Models\Auto;
use App\Services\VideoAutoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class VideoAutoController extends Controller
{
    public function __construct(private VideoAutoService $videos) {}

    public function store(Request $request, Auto $auto): JsonResponse
    {
        abort_if($auto->vendido, 422, 'No se puede generar un video para un auto vendido.');
        $data = $request->validate([
            'tomas' => ['required', 'array', 'list', 'min:1', 'max:6'],
            'tomas.*' => ['integer', 'min:1', 'distinct'],
        ], [
            'tomas.required' => 'Selecciona al menos una toma.',
            'tomas.max' => 'Selecciona hasta seis tomas.',
            'tomas.*.distinct' => 'No repitas la misma foto.',
        ]);

        return response()->json($this->videos->start($auto, array_map('intval', $data['tomas']), (int) $request->session()->get('haro_admin.id')))
            ->header('Cache-Control', 'private, no-store');
    }

    public function refresh(Request $request, Auto $auto): JsonResponse
    {
        return response()->json($this->videos->refresh($auto->id, (int) $request->session()->get('haro_admin.id')));
    }

    public function desktop(Request $request, Auto $auto): JsonResponse
    {
        $data = $request->validate(['action' => 'required|in:open,cancel', 'reference' => 'required|uuid']);

        return response()->json($this->videos->desktop($auto->id, (int) $request->session()->get('haro_admin.id'), $data))
            ->header('Cache-Control', 'private, no-store');
    }
}
