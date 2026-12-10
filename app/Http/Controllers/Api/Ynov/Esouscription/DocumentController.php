<?php

namespace App\Http\Controllers\Api\Ynov\Esouscription;

use App\Http\Controllers\Controller;
use App\Mail\CustomerMail;
use App\Models\Api\Ynov\Esouscription\Document;
use App\Models\Api\Ynov\parameter\ActivityLog;
use App\Services\Api\Ynov\Documents\DocumentService;
use App\Services\DocumentUploadService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class DocumentController extends Controller
{

    protected DocumentUploadService $uploadService;
    protected DocumentService $documentService;

    public function __construct(DocumentUploadService $uploadService, DocumentService $documentService)
    {
        $this->uploadService = $uploadService;
        $this->documentService = $documentService;
    }
    /**
     * Liste tous les documents (avec pagination et filtres).
     */
    public function getDocuments(Request $request): JsonResponse
    {
        try {
            $query = Document::query();

            // Filtres optionnels
            if ($request->filled('statut')) {
                $query->where('statut', $request->statut);
            }

            if ($request->filled('reference_uuid')) {
                $query->where('reference_uuid', $request->reference_uuid);
            }

            if ($request->filled('source')) {
                $query->where('source', $request->source);
            }

            // Recherche par nom ou libellé
            if ($request->filled('search')) {
                $search = $request->search;
                $query->where(function ($q) use ($search) {
                    $q->where('nom_fichier', 'like', "%{$search}%")
                        ->orWhere('libelle', 'like', "%{$search}%");
                });
            }

            // Inclure les documents supprimés si demandé
            if ($request->boolean('with_trashed')) {
                $query->withTrashed();
            }

            // Uniquement les supprimés
            if ($request->boolean('only_trashed')) {
                $query->onlyTrashed();
            }

            $perPage = $request->integer('per_page', 15);
            $documents = $query->orderByDesc('created_at')->paginate($perPage);

            return response()->json([
                'success' => true,
                'message' => 'Liste des documents récupérée avec succès.',
                'data'    => $documents,
            ], 200);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la récupération des documents.',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Créer un nouveau document.
     */
    public function storeDoc(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'reference_uuid' => 'nullable|string|max:255',
            'nom_fichier'    => 'required|string|max:255',
            'libelle'        => 'nullable|string|max:255',
            'source'         => 'nullable|string|max:255',
            'chemin'         => 'required|string|max:500',
            'type_document'  => 'nullable|string|max:100',
            'taille_fichier' => 'nullable|integer|min:0',
            'mime_type'      => 'nullable|string|max:150',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur de validation.',
                'errors'  => $validator->errors(),
            ], 422);
        }

        DB::beginTransaction();

        try {
            $data = $validator->validated();

            // Nettoyer le chemin : convertir l'URL complète en chemin relatif
            $cheminComplet = $data['chemin'];
            $urlBase = config('documents.url_prefix');

            // Si le chemin est une URL complète, extraire le chemin relatif
            if (str_starts_with($cheminComplet, 'http')) {
                $cheminRelatif = str_replace($urlBase, '', $cheminComplet);
                $cheminRelatif = ltrim($cheminRelatif, '/');
            } else {
                // Sinon, supprimer le préfixe DOC_PATH s'il est présent
                $docPath = env('DOC_PATH', '');
                if ($docPath && str_starts_with($cheminComplet, $docPath)) {
                    $cheminRelatif = substr($cheminComplet, strlen($docPath));
                    $cheminRelatif = ltrim($cheminRelatif, '/');
                } else {
                    $cheminRelatif = ltrim($cheminComplet, '/');
                }
            }

            // Vérifier que le fichier existe sur le disque
            $disk = Storage::disk(config('documents.disk'));
            if (!$disk->exists($cheminRelatif)) {
                Log::warning('storeDoc: fichier introuvable sur le disque', [
                    'chemin_relatif' => $cheminRelatif,
                    'chemin_complet' => $cheminComplet,
                    'nom_fichier' => $data['nom_fichier'],
                ]);
                DB::rollBack();
                return response()->json([
                    'success' => false,
                    'message' => 'Le fichier n\'existe pas sur le disque de stockage.',
                    'chemin' => $cheminRelatif,
                ], 404);
            }

            // Utiliser DocumentService pour la logique de type document
            $typeDocument = $this->documentService->devinerTypeDocument(
                pathinfo($data['nom_fichier'], PATHINFO_EXTENSION),
                $data['mime_type'] ?? 'application/octet-stream'
            );

            $document = Document::create([
                'uuid_document' => Str::uuid(),
                'reference_uuid' => $data['reference_uuid'],
                'nom_fichier' => $data['nom_fichier'],
                'libelle' => $data['libelle'],
                'source' => $data['source'],
                'chemin' => $cheminRelatif, // Stocker le chemin relatif, pas l'URL complète
                'type_document' => $typeDocument,
                'taille_fichier' => $data['taille_fichier'] ?? $disk->size($cheminRelatif),
                'mime_type' => $data['mime_type'] ?? $disk->mimeType($cheminRelatif),
                'statut' => 'actif',
            ]);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Document créé avec succès.',
                'data'    => $document,
            ], 201);
        } catch (\Throwable $e) {
            DB::rollBack();

            Log::error('storeDoc: erreur création document', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la création du document.',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }

    public function uploadDoc(Request $request): JsonResponse
    {
        // --- 1. Validation de la requête ---
        $validator = Validator::make($request->all(), [
            'fichier'        => 'required|file|max:' . config('documents.max_size'),
            'reference_uuid' => 'required|string|max:255',
            'libelle'        => 'nullable|string|max:255',
            'recipeMail'     => 'nullable|email|max:255',
            'source'         => 'required|string|max:255',
            'type_document'  => 'nullable|string|max:100',
            'created_by'     => 'required|string|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur de validation.',
                'errors'  => $validator->errors(),
            ], 422);
        }

        try {
            // --- 2. Utiliser DocumentService pour le stockage complet ---
            $payload = [
                'reference_uuid' => $request->input('reference_uuid'),
                'source'         => $request->input('source'),
                'created_by'     => $request->input('created_by'),
                'documents'      => [[
                    'file'    => $validator->validated()['fichier'],
                    'libelle' => $request->input('libelle'),
                ]],
            ];

            $documentStore = $this->documentService->createDocument($payload);

            if (!$documentStore || (is_array($documentStore) && isset($documentStore['success']) && !$documentStore['success'])) {
                return response()->json([
                    'success' => false,
                    'message' => 'Échec de l\'enregistrement du document.',
                    'errors'  => is_array($documentStore) ? ($documentStore['errors'] ?? null) : null,
                ], 500);
            }

            // DocumentService retourne soit un document seul, soit un tableau
            $document = is_array($documentStore) && isset($documentStore['document'])
                ? $documentStore['document']
                : $documentStore;

            $resultat = is_array($documentStore) && isset($documentStore['document'])
                ? $documentStore
                : ['document' => $documentStore];

            // --- 3. Envoi mail du bulletin si demandé ---
            $adherentEmail = $validator->validated()['recipeMail'] ?? null;

            if ($adherentEmail !== null && $adherentEmail !== '') {
                $bulletinDoc = Document::where('reference_uuid', $request->input('reference_uuid'))
                    ->where('libelle', 'like', '%bullet%')
                    ->first();

                if (!$bulletinDoc) {
                    Log::warning("Aucun bulletin trouvé pour le contrat : {$request->input('reference_uuid')}");
                } else {
                    try {
                        $this->sendMail($adherentEmail, $bulletinDoc);
                        Log::info("Bulletin envoyé au souscripteur pour le contrat : {$request->input('reference_uuid')}");
                    } catch (\Throwable $e) {
                        Log::error('Erreur lors de l\'envoi du bulletin par mail : ' . $e->getMessage(), [
                            'contrat_uuid' => $request->input('reference_uuid'),
                            'trace' => $e->getTraceAsString(),
                        ]);
                    }
                }
            }

            return response()->json([
                'success' => true,
                'message' => 'Fichier uploadé et document créé avec succès.',
                'data'    => [
                    'document'       => $document,
                    'nom_original'   => $validator->validated()['fichier']->getClientOriginalName(),
                    'nom_stocke'     => $resultat['nom_stocke'] ?? null,
                    'extension'      => $resultat['extension'] ?? null,
                    'mime_type'      => $resultat['mime_type'] ?? null,
                    'taille'         => $resultat['taille'] ?? null,
                    'compresse'      => $resultat['compresse'] ?? false,
                    'dimensions'     => $resultat['dimensions'] ?? null,
                    'chemin_relatif' => $resultat['chemin_relatif'] ?? $document->chemin,
                    'url_publique'   => $resultat['url_publique'] ?? $document->url,
                ],
            ], 201);
        } catch (\Throwable $e) {
            Log::error('Erreur lors de l\'upload du document', [
                'message' => $e->getMessage(),
                'trace'   => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de l\'upload du document.',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }

    private function sendMail(string $recipient, Document $bulletinDoc): void
    {
        if (!$bulletinDoc->chemin || !Storage::disk(config('documents.disk'))->exists($bulletinDoc->chemin)) {
            throw new \RuntimeException("Le fichier du bulletin est introuvable : {$bulletinDoc->nom_fichier}");
        }

        $urlDocument = $bulletinDoc->url;

        $mailData = [
            'title' => 'Félicitations et bienvenue chez YAKO AFRICA Assurances Vie ! 🎉',
            'btnLink' => $urlDocument,
            'btnText' => 'Télécharger mon bulletin',
            'documents' => $urlDocument,
            'attachment' => [
                'disk' => config('documents.disk'),
                'path' => $bulletinDoc->chemin,
                'name' => $bulletinDoc->nom_fichier,
                'mime' => $bulletinDoc->mime_type,
            ],
        ];

        $emailSubject = 'Félicitations et bienvenue chez YAKO AFRICA Assurances Vie ! 🎉';

        Mail::to($recipient)->send(new CustomerMail($mailData, $emailSubject));
    }

    public function uploadMultidoc(Request $request): JsonResponse
    {
        // --- 1. Validation ---
        $validator = Validator::make($request->all(), [
            'reference_uuid' => 'required|uuid',
            'source'         => 'required|string|max:255',
            'created_by'     => 'required|string|max:255',
            'documents'                       => 'required|array|min:1',
            'documents.*.groupe'              => 'required|string|max:100',
            'documents.*.fichiers'            => 'required|array|min:1',
            'documents.*.fichiers.*.file'     => 'required|file|max:' . config('documents.max_size'),
            'documents.*.fichiers.*.libelle'  => 'nullable|string|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur de validation.',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $referenceUuid = $request->input('reference_uuid');
        $source        = $request->input('source');
        $createdBy     = $request->input('created_by');

        // ✅ IMPORTANT : utiliser all() pour récupérer les UploadedFile
        $documents = $request->all()['documents'] ?? [];

        try {
            // Convertir la structure groupée en structure plate pour DocumentService
            $documentsData = [];
            $typeMapping = []; // Pour garder la trace du type_document par fichier

            foreach ($documents as $groupe) {
                $typeDocumentGroupe = $groupe['groupe'] ?? null;
                $fichiers           = $groupe['fichiers'] ?? [];

                foreach ($fichiers as $fichierData) {
                    /** @var \Illuminate\Http\UploadedFile|null $file */
                    $file = $fichierData['file'] ?? null;

                    if (!$file instanceof \Illuminate\Http\UploadedFile) {
                        continue;
                    }

                    $documentsData[] = [
                        'file'    => $file,
                        'libelle' => $fichierData['libelle'] ?? null,
                        'type_document' => $typeDocumentGroupe,
                    ];
                }
            }

            if (empty($documentsData)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Aucun fichier valide fourni.',
                ], 422);
            }

            // --- 2. Utiliser DocumentService pour le stockage complet ---
            $payload = [
                'reference_uuid' => $referenceUuid,
                'source'         => $source,
                'created_by'     => $createdBy,
                'documents'      => $documentsData,
            ];

            $documentStore = $this->documentService->createDocument($payload);

            if (!$documentStore || (is_array($documentStore) && isset($documentStore['success']) && !$documentStore['success'])) {
                return response()->json([
                    'success' => false,
                    'message' => 'Échec de l\'enregistrement des documents.',
                    'errors'  => is_array($documentStore) ? ($documentStore['errors'] ?? null) : null,
                ], 500);
            }

            // Normaliser la réponse (DocumentService retourne soit un tableau de documents, soit un seul)
            $documentsCrees = is_array($documentStore) ? $documentStore : [$documentStore];

            // Mapper les résultats avec les informations du groupe
            $results = [];
            foreach ($documentsCrees as $docData) {
                if (!is_array($docData) || !isset($docData['document'])) {
                    continue;
                }

                $document = $docData['document'];
                $results[] = [
                    'document'       => $document,
                    'nom_original'   => $docData['nom_original'] ?? null,
                    'nom_stocke'     => $docData['nom_stocke'] ?? null,
                    'extension'      => $docData['extension'] ?? null,
                    'mime_type'      => $docData['mime_type'] ?? null,
                    'taille'         => $docData['taille'] ?? null,
                    'compresse'      => $docData['compresse'] ?? false,
                    'dimensions'     => $docData['dimensions'] ?? null,
                    'chemin_relatif' => $docData['chemin_relatif'] ?? null,
                    'url_publique'   => $docData['url_publique'] ?? null,
                    'type_document'  => $document->type_document ?? null,
                ];
            }

            return response()->json([
                'success' => true,
                'message' => count($results) . ' document(s) enregistré(s) avec succès.',
                'total'   => count($results),
                'data'    => $results,
            ], 201);
        } catch (\Throwable $e) {
            Log::error('[uploadMultidoc] Erreur', [
                'message' => $e->getMessage(),
                'trace'   => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de l\'enregistrement des documents.',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }

    private function devinerTypeDocument(string $extension, string $mimeType): string
    {
        $extension = strtolower($extension);

        $mapping = [
            'pdf'  => 'pdf',
            'doc'  => 'word',
            'docx' => 'word',
            'xls'  => 'excel',
            'xlsx' => 'excel',
            'csv'  => 'csv',
            'ppt'  => 'powerpoint',
            'pptx' => 'powerpoint',
            'jpg'  => 'image',
            'jpeg' => 'image',
            'png'  => 'image',
            'gif'  => 'image',
            'svg'  => 'image',
            'webp' => 'image',
            'zip'  => 'archive',
            'rar'  => 'archive',
            'txt'  => 'texte',
        ];

        if (isset($mapping[$extension])) {
            return $mapping[$extension];
        }

        if (Str::startsWith($mimeType, 'image/')) return 'image';
        if (Str::startsWith($mimeType, 'video/')) return 'video';
        if (Str::startsWith($mimeType, 'audio/')) return 'audio';
        if (Str::startsWith($mimeType, 'text/'))  return 'texte';

        return 'autre';
    }

    /**
     * Afficher un document spécifique.
     */
    public function showDocument(string $uuid): JsonResponse
    {
        try {
            $document = Document::withTrashed()->where('uuid_document', $uuid)->first();

            if (!$document) {
                return response()->json([
                    'success' => false,
                    'message' => 'Document introuvable.',
                ], 404);
            }

            $url = url('preview/doc/' . $document->nom_fichier); // env('APP_URL') . 'preview/doc/' . $document->nom_fichier;
            // $url = env('APP_URL') . 'preview/doc/' . $document->nom_fichier;

            return response()->json([
                'success' => true,
                'message' => 'Document récupéré avec succès.',
                'data' => $document,
                'preview_url' => $url,
            ], 200);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la récupération du document.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Mettre à jour un document existant.
     */
    public function updateDocument(Request $request, string $uuid): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'reference_uuid' => 'sometimes|nullable|string|max:255',
            'nom_fichier'    => 'sometimes|required|string|max:255',
            'libelle'        => 'sometimes|nullable|string|max:255',
            'source'         => 'sometimes|nullable|string|max:255',
            'type_document'  => 'sometimes|nullable|string|max:100',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur de validation.',
                'errors'  => $validator->errors(),
            ], 422);
        }

        DB::beginTransaction();

        try {
            $document = Document::where('uuid_document', $uuid)->first();

            if (!$document) {
                return response()->json([
                    'success' => false,
                    'message' => 'Document introuvable.',
                ], 404);
            }

            $oldValues = $document->toArray();
            $data = $validator->validated();
            $data['update_by'] = $request->user()?->uuid_user;
            $data['updated_at'] = $request->input('updated_at');

            $document->update($data);

            ActivityLog::log([
                'user_uuid' => $request->user()?->uuid_user,
                'action' => 'update',
                'action_type' => 'crud',
                'module' => 'documents',
                'description' => "Mise à jour des métadonnées du document : {$document->libelle}",
                'resource_type' => 'document',
                'resource_id' => $document->uuid_document,
                'old_values' => $oldValues,
                'new_values' => $document->fresh()->toArray(),
                'level' => 'info',
            ]);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Document mis à jour avec succès.',
                'data'    => $document->fresh(),
            ], 200);
        } catch (\Throwable $e) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la mise à jour du document.',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Suppression logique (soft delete) d'un document.
     */
    public function destroyDocument(Request $request, string $uuid): JsonResponse
    {
        DB::beginTransaction();

        try {
            $document = Document::where('uuid_document', $uuid)->first();

            if (!$document) {
                return response()->json([
                    'success' => false,
                    'message' => 'Document introuvable ou déjà supprimé.',
                ], 404);
            }

            $oldValues = $document->toArray();
            $document->delete_by = $request->user()?->uuid_user ?? $request->input('delete_by');
            $document->save();
            $document->delete(); // soft delete

            ActivityLog::log([
                'user_uuid' => $request->user()?->uuid_user,
                'action' => 'delete',
                'action_type' => 'crud',
                'module' => 'documents',
                'description' => "Suppression logique du document : {$document->libelle}",
                'resource_type' => 'document',
                'resource_id' => $document->uuid_document,
                'old_values' => $oldValues,
                'new_values' => ['deleted_at' => $document->fresh()->deleted_at],
                'level' => 'warning',
            ]);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Document supprimé avec succès (suppression logique).',
            ], 200);
        } catch (\Throwable $e) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la suppression du document.',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Restaurer un document supprimé.
     */
    public function restoreDocument(Request $request, string $uuid): JsonResponse
    {
        DB::beginTransaction();

        try {
            $document = Document::onlyTrashed()->where('uuid_document', $uuid)->first();

            if (!$document) {
                return response()->json([
                    'success' => false,
                    'message' => 'Document introuvable ou non supprimé.',
                ], 404);
            }

            $oldValues = $document->toArray();
            $document->restore();
            $document->delete_by = null;
            $document->save();

            ActivityLog::log([
                'user_uuid' => $request->user()?->uuid_user,
                'action' => 'restore',
                'action_type' => 'crud',
                'module' => 'documents',
                'description' => "Restauration du document : {$document->libelle}",
                'resource_type' => 'document',
                'resource_id' => $document->uuid_document,
                'old_values' => $oldValues,
                'new_values' => $document->fresh()->toArray(),
                'level' => 'info',
            ]);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Document restauré avec succès.',
                'data'    => $document->fresh(),
            ], 200);
        } catch (\Throwable $e) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la restauration du document.',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }


    public function forceDeleteDocument(Request $request, string $uuid): JsonResponse
    {
        DB::beginTransaction();

        try {
            $document = Document::withTrashed()->where('uuid_document', $uuid)->first();

            if (!$document) {
                return response()->json([
                    'success' => false,
                    'message' => 'Document introuvable.',
                ], 404);
            }

            // On garde le chemin en mémoire avant suppression en BDD
            $cheminEnregistre = $document->chemin;
            $oldValues = $document->toArray();

            // --- 1. Suppression du fichier physique ---
            $cheminRelatif = $this->extraireCheminRelatif($cheminEnregistre);
            $disque = Storage::disk(config('documents.disk'));

            if ($cheminRelatif && $disque->exists($cheminRelatif)) {
                try {
                    $disque->delete($cheminRelatif);
                    Log::info('[forceDelete] Fichier supprimé', [
                        'uuid'   => $uuid,
                        'chemin' => $cheminRelatif,
                    ]);
                } catch (\Throwable $e) {
                    // On log mais on ne bloque pas : la BDD doit être nettoyée
                    Log::warning('[forceDelete] Échec suppression fichier', [
                        'uuid'   => $uuid,
                        'chemin' => $cheminRelatif,
                        'erreur' => $e->getMessage(),
                    ]);
                }
            } else {
                Log::info('[forceDelete] Fichier déjà absent', [
                    'uuid'   => $uuid,
                    'chemin' => $cheminEnregistre,
                ]);
            }

            // --- 2. Suppression en BDD ---
            $document->forceDelete();

            ActivityLog::log([
                'user_uuid' => $request->user()?->uuid_user,
                'action' => 'force_delete',
                'action_type' => 'crud',
                'module' => 'documents',
                'description' => "Suppression définitive du document : {$oldValues['libelle']}",
                'resource_type' => 'document',
                'resource_id' => $uuid,
                'old_values' => $oldValues,
                'level' => 'warning',
            ]);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Document supprimé définitivement.',
            ], 200);
        } catch (\Throwable $e) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la suppression définitive.',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Extrait le chemin relatif (année/mois/fichier) depuis la valeur stockée
     * dans la colonne `chemin`, qui peut être :
     *  - un chemin relatif : 2026/11/x.pdf
     *  - une URL complète   : https://app/docnumerises/TEST/2026/11/x.pdf
     */
    protected function extraireCheminRelatif(?string $chemin): ?string
    {
        if (empty($chemin)) {
            return null;
        }

        $chemin = trim($chemin);

        // URL complète → on récupère le chemin après /docnumerises/{PROD|TEST}/
        if (Str::contains($chemin, '://')) {
            $path = parse_url($chemin, PHP_URL_PATH) ?: '';
            if (preg_match('#/docnumerises/(?:PROD|TEST)/(.*)$#', $path, $m)) {
                return ltrim($m[1], '/');
            }

            return ltrim($path, '/');
        }

        return ltrim($chemin, '/\\');
    }

    public function getTrashedDocuments(): JsonResponse
    {
        $documents = Document::onlyTrashed()->get();

        return response()->json([
            'success' => true,
            'message' => 'Liste des documents supprimés.',
            'count'   => $documents->count(),
            'data'    => $documents,
        ], 200);
    }

}
