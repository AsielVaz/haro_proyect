<?php

namespace App\Http\Controllers;

use App\Services\KlingCli;
use App\Services\VideoAutoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class KlingWorkerController extends Controller
{
    public function __invoke(Request $request, VideoAutoService $videos, KlingCli $cli): JsonResponse
    {
        $secret = (string) config('services.kling.worker_token');
        abort_unless($cli->enabled() && $request->secure() && strlen($secret) >= 64
            && blank(config('services.kling.worker_url')), 404);
        abort_unless(hash_equals($secret, (string) $request->bearerToken()), 403);

        $data = $request->validate([
            'action' => ['required', 'in:next,reserve,report'],
            'auto' => ['required_unless:action,next', 'integer', 'min:1'],
            'reference' => ['required_unless:action,next', 'uuid'],
            'task_id' => ['nullable', 'string', 'max:4096'],
            'status' => ['required_if:action,report', 'in:submitted,processing,succeeded,failed,rejected,unknown'],
            'url' => ['nullable', 'string', 'max:8192'],
        ]);

        $result = $data['action'] === 'next' ? $videos->next(true) : $videos->updateLocal($data);

        return response()->json($result)->header('Cache-Control', 'private, no-store');
    }
}
