<?php

namespace App\Http\Controllers;

use App\Services\AutoMedia;
use App\Services\KlingCli;
use App\Services\VideoAutoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class KlingWorkerController extends Controller
{
    public function desktop(Request $request, VideoAutoService $videos, KlingCli $cli): JsonResponse
    {
        abort_unless($cli->desktop() && ($request->secure() || (app()->isLocal() && $request->ip() === '127.0.0.1')), 404);
        $secret = (string) $request->bearerToken();
        abort_unless(preg_match('/^[a-f0-9]{64}$/D', $secret), 403);
        $data = $request->validate([
            'auto' => ['required', 'integer', 'min:1'],
            'reference' => ['required', 'uuid'],
            'action' => ['required', 'in:claim,reserve,report,cancel'],
            'clip' => ['sometimes', 'string', 'max:32'],
            'task_id' => ['required_if:status,succeeded', 'nullable', 'string', 'max:4096'],
            'status' => ['required_if:action,report', 'in:submitted,processing,succeeded,failed,rejected,unknown'],
            'video' => ['exclude_unless:status,succeeded', 'bail', 'required', 'file', 'max:'.(AutoMedia::VIDEO_MB * 1024), 'mimetypes:video/mp4'],
        ]);

        return response()->json($videos->updateLocal($data, $secret))->header('Cache-Control', 'private, no-store');
    }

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
