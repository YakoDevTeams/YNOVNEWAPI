<?php

namespace App\Http\Controllers\Api\Ynov\Esouscription;

use App\Http\Controllers\Controller;
use App\Mail\CustomerMail;
use App\Models\Api\Ynov\Esouscription\Document;
use App\Models\Api\Ynov\parameter\ActivityLog;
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

    public function __construct(DocumentUploadService $uploadService)
    {
        $this->uploadService = $uploadService;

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

            $document = Document::create([
                'uuid_document' => Str::uuid(),
                'reference_uuid' => $data['reference_uuid'],
                'nom_fichier' => $data['nom_fichier'],
                'libelle' => $data['libelle'],
                'source' => $data['source'],
                'chemin' => env('DOC_PATH') . $data['chemin'],
                'type_document' => $data['type_document'],
                'taille_fichier' => $data['taille_fichier'],
                'mime_type' => $data['mime_type'],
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

        /** @var \Illuminate\Http\UploadedFile $file */
        $file      = $validator->validated()['fichier'];
        $extension = strtolower($file->getClientOriginalExtension());

        // --- 2. Vérification de l'extension (whitelist) ---
        $extensionsAutorisees = config('documents.allowed_extensions', []);
        if (!in_array($extension, $extensionsAutorisees, true)) {
            return response()->json([
                'success' => false,
                'message' => "Extension non autorisée : .{$extension}",
                'allowed' => $extensionsAutorisees,
            ], 422);
        }

        DB::beginTransaction();

        $cheminRelatif = null;

        try {
            // --- 3. Traitement via le service (compression + stockage) ---
            $resultat = $this->uploadService->traiter($file, $request->input('source'));

            $cheminRelatif = $resultat['chemin_relatif'];

            // --- 4. Type de document (fourni ou deviné) ---
            $typeDocument = $request->input('type_document')
                ?? $this->devinerTypeDocument($resultat['extension'], $resultat['mime_type']);

            // --- 5. Enregistrement en BDD ---
            $document = Document::create([
                'uuid_document'  => (string) Str::uuid(),
                'reference_uuid' => $request->input('reference_uuid'),
                // 'nom_fichier'    => $file->getClientOriginalName(),
                'nom_fichier'    => $resultat['nom_stocke'] ?? $file->getClientOriginalName(),
                'libelle'        => $request->input('libelle')
                    ?? pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME),
                'source'         => $request->input('source'),
                'chemin'         => $resultat['url_publique'],
                'type_document'  => $typeDocument,
                'taille_fichier' => $resultat['taille'],
                'mime_type'      => $resultat['mime_type'],
                'statut'         => 'actif',
                'created_by'     => $request->input('created_by'),
            ]);

            ActivityLog::log([
                'user_uuid' => $request->user()?->uuid_user,
                'action' => 'create',
                'action_type' => 'crud',
                'module' => 'documents',
                'description' => "Upload du document : {$document->libelle}",
                'resource_type' => 'document',
                'resource_id' => $document->uuid_document,
                'new_values' => $document->toArray(),
                'level' => 'info',
            ]);

            DB::commit();

            $adherentEmail = $validator->validated()['recipeMail'] ?? null;

            if ($adherentEmail !== null && $adherentEmail !== '') {
                $bulletinDoc = Document::where('reference_uuid', $request->input('reference_uuid'))
                    ->where('libelle', 'like', '%bullet%')
                    ->first();

                if (!$bulletinDoc) {
                    Log::warning("Aucun bulletin trouvé pour le contrat : {$request->input('reference_uuid')}");
                } else {
                    try {
                        // Vérifier que le fichier existe sur le disque avant d'envoyer
                        $disk = Storage::disk(config('documents.disk'));
                        if (!$bulletinDoc->chemin || !$disk->exists($bulletinDoc->chemin)) {
                            Log::warning("Bulletin trouvé mais fichier absent du disque", [
                                'contrat_uuid' => $request->input('reference_uuid'),
                                'chemin' => $bulletinDoc->chemin,
                                'nom_fichier' => $bulletinDoc->nom_fichier,
                            ]);
                        } else {
                            $this->sendMail($adherentEmail, $bulletinDoc);
                            Log::info("Bulletin envoyé au souscripteur pour le contrat : {$request->input('reference_uuid')}");
                        }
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
                    'nom_original'   => $file->getClientOriginalName(),
                    'nom_stocke'     => $resultat['nom_stocke'],
                    'extension'      => $resultat['extension'],
                    'mime_type'      => $resultat['mime_type'],
                    'taille'         => $resultat['taille'],
                    'compresse'      => $resultat['compresse'],
                    'dimensions'     => $resultat['dimensions'],
                    'chemin_relatif' => $cheminRelatif,
                    'url_publique'   => $resultat['url_publique'],
                ],
            ], 201);
        } catch (\Throwable $e) {
            DB::rollBack();

            // Nettoyage du fichier orphelin si la BDD a échoué
            if ($cheminRelatif) {
                $this->uploadService->supprimer($cheminRelatif);
            }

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
        $extensionsAutorisees = config('documents.allowed_extensions', []);

        // ✅ IMPORTANT : utiliser all() pour récupérer les UploadedFile
        $documents = $request->all()['documents'] ?? [];

        DB::beginTransaction();

        // Suivi des fichiers physiques créés (pour rollback)
        $cheminsCrees = [];
        $documentsCrees = [];

        try {
            foreach ($documents as $groupe) {
                $typeDocumentGroupe = $groupe['groupe'] ?? null;
                $fichiers           = $groupe['fichiers'] ?? [];

                foreach ($fichiers as $fichierData) {
                    /** @var \Illuminate\Http\UploadedFile|null $file */
                    $file = $fichierData['file'] ?? null;

                    if (!$file instanceof \Illuminate\Http\UploadedFile) {
                        continue;
                    }

                    // --- Vérification extension (comme uploadDoc) ---
                    $extension = strtolower($file->getClientOriginalExtension());
                    if (!in_array($extension, $extensionsAutorisees, true)) {
                        throw new \RuntimeException(
                            "Extension non autorisée : .{$extension} (fichier {$file->getClientOriginalName()})"
                        );
                    }

                    // --- Traitement via le MÊME service que uploadDoc ---
                    // Compression images + stockage sur le disque 'docnumerises' + nom unique
                    $resultat = $this->uploadService->traiter($file, $source);
                    $cheminsCrees[] = $resultat['chemin_relatif'];

                    // --- Type de document ---
                    // Priorité : le groupe (ex: 'bulletin_souscription') s'il est fourni,
                    // sinon on devine à partir de l'extension/mime (comme uploadDoc)
                    $typeDocument = $typeDocumentGroupe
                        ?: $this->devinerTypeDocument($resultat['extension'], $resultat['mime_type']);

                    // --- Enregistrement en BDD ---
                    $document = Document::create([
                        'uuid_document'  => (string) Str::uuid(),
                        'reference_uuid' => $referenceUuid,
                        'nom_fichier'    => $resultat['nom_stocke'] ?? $file->getClientOriginalName(),
                        'libelle'        => $fichierData['libelle']
                            ?? pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME),
                        'source'         => $source,
                        'chemin'         => $resultat['url_publique'],
                        'type_document'  => $typeDocument,
                        'taille_fichier' => $resultat['taille'],
                        'mime_type'      => $resultat['mime_type'],
                        'statut'         => 'actif',
                        'created_by'     => $createdBy,
                    ]);

                    ActivityLog::log([
                        'user_uuid' => $request->user()?->uuid_user,
                        'action' => 'create',
                        'action_type' => 'crud',
                        'module' => 'documents',
                        'description' => "Upload du document : {$document->libelle}",
                        'resource_type' => 'document',
                        'resource_id' => $document->uuid_document,
                        'new_values' => $document->toArray(),
                        'level' => 'info',
                    ]);

                    $documentsCrees[] = [
                        'document'       => $document,
                        'nom_original'   => $file->getClientOriginalName(),
                        'nom_stocke'     => $resultat['nom_stocke'],
                        'extension'      => $resultat['extension'],
                        'mime_type'      => $resultat['mime_type'],
                        'taille'         => $resultat['taille'],
                        'compresse'      => $resultat['compresse'],
                        'dimensions'     => $resultat['dimensions'],
                        'chemin_relatif' => $resultat['chemin_relatif'],
                        'url_publique'   => $resultat['url_publique'],
                    ];
                }
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => count($documentsCrees) . ' document(s) enregistré(s) avec succès.',
                'total'   => count($documentsCrees),
                'data'    => $documentsCrees,
            ], 201);
        } catch (\Throwable $e) {
            DB::rollBack();

            // Nettoyage : on supprime tous les fichiers déjà stockés
            foreach ($cheminsCrees as $chemin) {
                $this->uploadService->supprimer($chemin);
            }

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




    
    /** * Lire un fichier depuis WebDAV */ 
    public function read()
    {
        try {
            $content = $this->webDav->get('docnumerises/test.txt');
            return response($content, 200)->header('Content-Type', 'text/plain');
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage(),], 500);
        }
    }
    /** * Envoyer un fichier sur WebDAV */ 
    public function upload()
    {
        try {
            $content = "Voici le contenu à envoyer sur le serveur WebDAV.";
            $this->webDav->put('docnumerises/test.txt', $content);
            return response()->json(['success' => true, 'message' => 'Fichier téléversé avec succès.',]);
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage(),], 500);
        }
    }
}
