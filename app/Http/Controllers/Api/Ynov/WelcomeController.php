<?php

namespace App\Http\Controllers\Api\Ynov;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

class WelcomeController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Bienvenue sur l\'API eSouscription',
            'code' => 'WELCOME',
        ]);
    }
}
