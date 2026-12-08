<?php

namespace App\Http\Controllers;

use App\Services\AdminDeploymentClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class AdminDeploymentController extends Controller
{
    public function start(Request $request, AdminDeploymentClient $deployment): JsonResponse
    {
        abort_unless($request->user()?->isAdmin(), 403);

        $validated = $request->validate([
            'target' => ['required', 'string', 'in:full,website,workers,worker,worker_pi,worker_general,worker_ore,worker_npc_price,worker_4,worker_pi_market,scheduler,discord_bot'],
        ]);

        try {
            return response()->json($deployment->start($validated['target']), 202);
        } catch (RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 503);
        }
    }

    public function status(Request $request, AdminDeploymentClient $deployment, ?string $runId = null): JsonResponse
    {
        abort_unless($request->user()?->isAdmin(), 403);

        try {
            return response()->json($deployment->status($runId));
        } catch (RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 503);
        }
    }
}
