<?php

namespace App\Http\Controllers\Api\Ynov;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;

class DeployHookController extends Controller
{
    public function hook(Request $request): JsonResponse
    {
        $expected = (string) config('services.deploy.hook_token', '');
        $provided = (string) $request->bearerToken();

        if ($expected === '' || $provided === '' || !hash_equals($expected, $provided)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized.',
            ], 401);
        }

        $commands = [
            'storage:link' => ['--force' => true],
        ];

        $results = [];
        $failed = false;

        foreach ($commands as $command => $parameters) {
            try {
                $exitCode = Artisan::call($command, $parameters);
                $results[$command] = [
                    'exit_code' => $exitCode,
                    'output' => trim(Artisan::output()),
                ];
            } catch (\Throwable $e) {
                Log::error('[DeployHook] ' . $command . ' failed', [
                    'message' => $e->getMessage(),
                ]);
                $results[$command] = [
                    'exit_code' => -1,
                    'output' => $e->getMessage(),
                ];
                $exitCode = -1;
            }
            $failed = $failed || $exitCode !== 0;
        }

        return response()->json([
            'success' => !$failed,
            'results' => $results,
        ], $failed ? 500 : 200);
    }
}
