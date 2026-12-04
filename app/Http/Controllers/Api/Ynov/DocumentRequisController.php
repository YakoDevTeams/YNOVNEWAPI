<?php

namespace App\Http\Controllers\Api\Ynov;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Ynov\StoreDocumentRequisRequest;
use App\Http\Requests\Api\Ynov\UpdateDocumentRequisRequest;
use App\Services\Api\Ynov\DocumentRequisService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class DocumentRequisController extends Controller
{
    public function __construct(
        private DocumentRequisService $documentRequisService
    ) {}

    public function index(Request $request): JsonResponse
    {
        $filters = $request->only(['search', 'status', 'module']);
        $perPage = $request->integer('per_page', 15);

        $documents = $this->documentRequisService->list($filters, $perPage);

        return response()->json([
            'success' => true,
            'message' => 'Liste des documents requis récupérée.',
            'code' => 'DOCUMENTS_REQUIS_LISTED',
            'data' => $documents->items(),
            'meta' => [
                'current_page' => $documents->currentPage(),
                'per_page' => $documents->perPage(),
                'total' => $documents->total(),
                'last_page' => $documents->lastPage(),
            ],
        ]);
    }

    public function actives(): JsonResponse
    {
        $documents = $this->documentRequisService->getActifs();

        return response()->json([
            'success' => true,
            'message' => 'Documents requis actifs récupérés.',
            'code' => 'DOCUMENTS_REQUIS_ACTIVE_LISTED',
            'data' => $documents,
        ]);
    }

    public function show(string $uuid): JsonResponse
    {
        $document = $this->documentRequisService->getByUuid($uuid);

        return response()->json([
            'success' => true,
            'message' => 'Détails du document requis.',
            'code' => 'DOCUMENT_REQUIS_FOUND',
            'data' => $document,
        ]);
    }

    public function store(StoreDocumentRequisRequest $request): JsonResponse
    {
        try {
            $document = $this->documentRequisService->create(
                $request->validated(),
                $request->user()->uuid_user
            );
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
                'code' => 'VALIDATION_ERROR',
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Document requis créé avec succès.',
            'code' => 'DOCUMENT_REQUIS_CREATED',
            'data' => $document,
        ], 201);
    }

    public function update(UpdateDocumentRequisRequest $request, string $uuid): JsonResponse
    {
        try {
            $document = $this->documentRequisService->update(
                $uuid,
                $request->validated(),
                $request->user()->uuid_user
            );
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
                'code' => 'VALIDATION_ERROR',
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Document requis mis à jour avec succès.',
            'code' => 'DOCUMENT_REQUIS_UPDATED',
            'data' => $document,
        ]);
    }

    public function toggle(Request $request, string $uuid): JsonResponse
    {
        $document = $this->documentRequisService->toggleStatus($uuid, $request->user()->uuid_user);

        return response()->json([
            'success' => true,
            'message' => 'Statut du document requis mis à jour.',
            'code' => 'DOCUMENT_REQUIS_TOGGLED',
            'data' => $document,
        ]);
    }

    public function destroy(Request $request, string $uuid): JsonResponse
    {
        $deleted = $this->documentRequisService->delete($uuid, $request->user()->uuid_user);

        if (!$deleted) {
            return response()->json([
                'success' => false,
                'message' => 'Impossible de supprimer ce document requis.',
                'code' => 'DOCUMENT_REQUIS_DELETE_FAILED',
            ], 400);
        }

        return response()->json([
            'success' => true,
            'message' => 'Document requis supprimé avec succès.',
            'code' => 'DOCUMENT_REQUIS_DELETED',
        ]);
    }
}
