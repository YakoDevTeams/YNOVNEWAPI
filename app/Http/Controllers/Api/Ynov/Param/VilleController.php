<?php

namespace App\Http\Controllers\Api\Ynov\Param;

use App\Http\Controllers\Controller;
use App\Models\Api\Ynov\parameter\ActivityLog;
use App\Models\Api\Ynov\parameter\Ville;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class VilleController extends Controller
{
    public function indexVilles(Request $request): JsonResponse
    {
        $query = Ville::query();
        $search = trim((string) $request->input('search', ''));

        if ($search !== '') {
            $query->where(function ($query) use ($search) {
                $query->where('codeVille', 'ILIKE', "{$search}%")
                    ->orWhere('MonLibelle', 'ILIKE', "{$search}%")
                    ->orWhere('MonPays', 'ILIKE', "{$search}%")
                    ->orWhereHas('pays', function ($q) use ($search) {
                        $q->where('MonLibelle', 'ILIKE', "{$search}%")
                            ->orWhere('codePays', 'ILIKE', "{$search}%");
                    });
            });
        }

        if ($request->has('code_pays')) {
            $query->where('MonPays', $request->input('code_pays'));
        }

        $perPage = $request->integer('per_page', 20);
        // $perPage = min(max($request->integer('per_page', 20), 1), 100);
        $villes = $query->with('pays')->orderBy('MonLibelle')->paginate($perPage);

        return response()->json([
            'success' => true,
            'message' => 'Liste des villes récupérée.',
            'code' => 'VILLES_LISTED',
            'data' => $villes,
        ]);
    }

    // public function indexVilles(Request $request): JsonResponse
    // {
    //     $query = Ville::query();
    //     $search = trim((string) $request->input('search', ''));
    //     $searchUpper = mb_strtoupper($search, 'UTF-8');

    //     if ($search !== '') {
    //         $query->where(function ($query) use ($search, $searchUpper) {
    //             $query->where('codeVille', 'LIKE', "%{$search}%")
    //                 ->orWhere('MonPays', 'LIKE', "%{$search}%")
    //                 ->orWhereHas('pays', function ($q) use ($search) {
    //                     $q->where('MonLibelle', 'LIKE', "%{$search}%")
    //                         ->orWhere('codePays', 'LIKE', "%{$search}%");
    //                 });

    //             // Recherche par mots-clés dans MonLibelle (au moins un mot doit correspondre)
    //             $words = preg_split('/\s+/', $searchUpper, -1, PREG_SPLIT_NO_EMPTY);
    //             if (count($words) > 0) {
    //                 $query->orWhere(function ($q) use ($words) {
    //                     foreach ($words as $word) {
    //                         $q->orWhere('MonLibelle', 'LIKE', "%{$word}%");
    //                     }
    //                 });
    //             }
    //         });
    //     }

    public function storeVille(Request $request): JsonResponse
    {
        $validated = $request->validate([
            
            'codeVille' => ['required', 'string', 'max:50', Rule::unique('villes', 'codeVille')],
            'MonLibelle' => ['required', 'string', 'max:255'],
            'MonPays' => ['required', 'string', 'max:10', 'exists:pays,codePays'],
        ]);

        $validated['uuid_ville'] = (string) Str::uuid();
 
        $ville = Ville::create($validated);

        ActivityLog::log([
            'user_uuid' => $request->user()->uuid_user,
            'action' => 'create',
            'action_type' => 'crud',
            'module' => 'villes',
            'description' => "Création de la ville : {$ville->MonLibelle}",
            'resource_type' => 'ville',
            'resource_id' => $ville->uuid_ville,
            'new_values' => $ville->toArray(),
            'level' => 'info',
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Ville créée avec succès.',
            'code' => 'VILLE_CREATED',
            'data' => $ville,
        ], 201);
    }

    public function show(string $uuid_ville): JsonResponse
    {
        $ville = Ville::where('uuid_ville', $uuid_ville)->firstOrFail();

        return response()->json([
            'success' => true,
            'message' => 'Détails de la ville.',
            'code' => 'VILLE_FOUND',
            'data' => $ville,
        ]);
    }

    public function update(Request $request, string $uuid_ville): JsonResponse
    {
        $ville = Ville::where('uuid_ville', $uuid_ville)->firstOrFail();
        $oldValues = $ville->toArray();

        $validated = $request->validate([
            'codeVille' => [
                'sometimes', 'required', 'string', 'max:50',
                Rule::unique('villes', 'codeVille')->ignore($ville->uuid_ville, 'uuid_ville'),
            ],
            'MonLibelle' => ['sometimes', 'required', 'string', 'max:255'],
            'MonPays' => ['sometimes', 'required', 'string', 'max:10', 'exists:pays,codePays'],
        ]);

        $ville->update($validated);

        ActivityLog::log([
            'user_uuid' => $request->user()->uuid_user,
            'action' => 'update',
            'action_type' => 'crud',
            'module' => 'villes',
            'description' => "Mise à jour de la ville : {$ville->MonLibelle}",
            'resource_type' => 'ville',
            'resource_id' => $ville->uuid_ville,
            'old_values' => $oldValues,
            'new_values' => $ville->fresh()->toArray(),
            'level' => 'info',
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Ville mise à jour avec succès.',
            'code' => 'VILLE_UPDATED',
            'data' => $ville->fresh(),
        ]);
    }

    public function destroy(Request $request, string $uuid_ville): JsonResponse
    {
        $ville = Ville::where('uuid_ville', $uuid_ville)->firstOrFail();
        $oldValues = $ville->toArray();
        $ville->delete();

        ActivityLog::log([
            'user_uuid' => $request->user()->uuid_user,
            'action' => 'delete',
            'action_type' => 'crud',
            'module' => 'villes',
            'description' => "Suppression de la ville : {$ville->MonLibelle}",
            'resource_type' => 'ville',
            'resource_id' => $ville->uuid_ville,
            'old_values' => $oldValues,
            'level' => 'warning',
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Ville supprimée avec succès.',
            'code' => 'VILLE_DELETED',
        ]);
    }

    
}
