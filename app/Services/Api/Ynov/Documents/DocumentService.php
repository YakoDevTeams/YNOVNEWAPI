<?php

namespace App\Services\Api\Ynov\Documents;

use App\Models\Api\Ynov\Esouscription\Document;
use App\Models\Api\Ynov\parameter\ActivityLog;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\Drivers\Imagick\Driver as ImagickDriver;
use Intervention\Image\ImageManager;

/**
 * Service d'upload de documents numérisés.
 *
 * Ce service centralise toute la logique de :
 *   - Stockage physique des fichiers (sur le disque configuré)
 *   - Compression automatique des images (jpg, jpeg, webp)
 *   - Génération de noms uniques (anti-collision)
 *   - Rollback (suppression) en cas d'erreur
 *
 * Il est appelé par DocumentController et retourne toujours un tableau
 * standardisé que le controller peut utiliser directement.
 */
class DocumentService
{
    /**
     * Nom du disque de stockage (ex: 'docnumerises').
     */
    protected string $disk;

    /**
     * Sous-dossier relatif (année/mois), ex: '2026/09'.
     */
    protected string $dossierRelatif;

    /**
     * Instance d'Intervention Image (driver GD ou Imagick).
     */
    protected ImageManager $manager;

    /**
     * Constructeur.
     *
     * Initialise le disque, le dossier du mois courant,
     * et le driver d'image (Imagick si dispo, sinon GD).
     */
    public function __construct()
    {
        $this->disk           = config('documents.disk');
        $this->dossierRelatif = now()->format('Y') . '/' . now()->format('m');
        $this->manager        = $this->creerManager();
    }

    /**
     * Crée un ou plusieurs documents en BDD + stocke les fichiers physiques.
     */
    public function createDocument(array $data = [], ?UploadedFile $file = null): mixed
    {
        $createdPaths   = [];
        $documentsCrees = [];
        $files          = [];
        $labelsByFile   = [];
        $failedFiles    = []; // Stocker les fichiers échoués avec raison

        // Cas 1 : un seul fichier passé directement
        if ($file instanceof UploadedFile) {
            // Vérifier que le fichier est valide
            if (!$file->isValid()) {
                Log::warning('DocumentService: fichier upload invalide ignoré (cas 1)', [
                    'error' => $file->getErrorMessage(),
                ]);
                return [
                    'success' => false,
                    'stored' => 0,
                    'failed' => 1,
                    'errors' => [$file->getErrorMessage()],
                ];
            }

            // Vérifier que le fichier existe et n'est pas un répertoire
            $realPath = $file->getRealPath();
            if (!$realPath || !is_file($realPath)) {
                Log::warning('DocumentService: fichier inexistant ou répertoire ignoré (cas 1)', [
                    'path' => $realPath,
                ]);
                return [
                    'success' => false,
                    'stored' => 0,
                    'failed' => 1,
                    'errors' => ['Fichier inexistant ou répertoire'],
                ];
            }

            $files[]        = $file;
            $labelsByFile[] = $data['libelle'] ?? null;
        }

        // Cas 2 : tableau de documents
        $typesByFile = [];
        foreach ($data['documents'] ?? [] as $entry) {
            if (!is_array($entry)) {
                continue;
            }

            $uploadedFile = $entry['file'] ?? null;

            if (!$uploadedFile instanceof UploadedFile) {
                continue;
            }

            // Vérifier que le fichier est valide (pas d'erreur d'upload)
            if (!$uploadedFile->isValid()) {
                $failedFiles[] = [
                    'libelle' => $entry['libelle'] ?? 'Document sans nom',
                    'error' => $uploadedFile->getErrorMessage(),
                ];
                Log::warning('DocumentService: fichier upload invalide ignoré', [
                    'error' => $uploadedFile->getErrorMessage(),
                    'libelle' => $entry['libelle'] ?? null,
                ]);
                continue;
            }

            // Vérifier que le fichier existe et n'est pas un répertoire
            $realPath = $uploadedFile->getRealPath();
            if (!$realPath || !is_file($realPath)) {
                $failedFiles[] = [
                    'libelle' => $entry['libelle'] ?? 'Document sans nom',
                    'error' => 'Fichier inexistant ou répertoire',
                ];
                Log::warning('DocumentService: fichier inexistant ou répertoire ignoré', [
                    'path' => $realPath,
                    'libelle' => $entry['libelle'] ?? null,
                ]);
                continue;
            }

            $files[]        = $uploadedFile;
            $labelsByFile[] = $entry['libelle'] ?? null;
            $typesByFile[]  = $entry['type_document'] ?? null; // Support type_document par document
        }

        if (empty($files)) {
            return [
                'success' => false,
                'stored' => 0,
                'failed' => count($failedFiles),
                'errors' => array_column($failedFiles, 'error'),
                'failed_details' => $failedFiles,
            ];
        }

        try {
            return DB::transaction(function () use ($data, $files, $labelsByFile, $typesByFile, &$documentsCrees, &$createdPaths) {
                foreach ($files as $index => $uploadedFile) {
                    $extension = strtolower($uploadedFile->getClientOriginalExtension());
                    $allowed   = config('documents.allowed_extensions', []);

                    if (!in_array($extension, $allowed, true)) {
                        throw new \RuntimeException("Extension non autorisée : .{$extension}");
                    }

                    $resultat      = $this->traiter($uploadedFile, $entry['source'] ?? $data['source'] ?? null);
                    $cheminRelatif = $resultat['chemin_relatif'];

                    if ($cheminRelatif) {
                        $createdPaths[] = $cheminRelatif;
                    }

                    // Utiliser le type_document fourni ou deviner
                    $typeDocument = $typesByFile[$index] ?? $this->devinerTypeDocument($resultat['extension'], $resultat['mime_type']);
                    $libelle      = $labelsByFile[$index]
                        ?? $data['libelle']
                        ?? pathinfo($uploadedFile->getClientOriginalName(), PATHINFO_FILENAME);

                    $document = Document::create([
                        'uuid_document'  => (string) Str::uuid(),
                        'reference_uuid' => $data['reference_uuid'] ?? null,
                        'nom_fichier'    => $resultat['nom_stocke'],
                        'libelle'        => $libelle,
                        'source'         => $data['source'] ?? null,
                        'chemin'         => $cheminRelatif,
                        'type_document'  => $typeDocument,
                        'taille_fichier' => $resultat['taille'],
                        'mime_type'      => $resultat['mime_type'],
                        'statut'         => 'actif',
                        'created_by'     => $data['created_by'] ?? null,
                    ]);

                    ActivityLog::log([
                        'user_uuid' => $data['created_by'] ?? null,
                        'action' => 'create',
                        'action_type' => 'crud',
                        'module' => 'documents',
                        'description' => "Création du document : {$document->libelle}",
                        'resource_type' => 'document',
                        'resource_id' => $document->uuid_document,
                        'new_values' => $document->toArray(),
                        'level' => 'info',
                    ]);

                    $documentsCrees[] = [
                        'document'       => $document,
                        'nom_original'   => $uploadedFile->getClientOriginalName(),
                        'nom_stocke'     => $resultat['nom_stocke'],
                        'extension'      => $resultat['extension'],
                        'mime_type'      => $resultat['mime_type'],
                        'taille'         => $resultat['taille'],
                        'compresse'      => $resultat['compresse'],
                        'dimensions'     => $resultat['dimensions'],
                        'chemin_relatif' => $cheminRelatif,
                        'url_publique'   => $resultat['url_publique'],
                    ];
                }

                $result = count($documentsCrees) === 1 ? $documentsCrees[0] : $documentsCrees;

                // Si des fichiers ont échoué, ajouter l'info au résultat
                if (!empty($failedFiles)) {
                    if (is_array($result)) {
                        $result['_failed_files'] = $failedFiles;
                    } else {
                        $result = ['document' => $result, '_failed_files' => $failedFiles];
                    }
                }

                return $result;
            });
        } catch (\Throwable $e) {
            Log::error('Erreur transaction documents', [
                'message' => $e->getMessage(),
                'trace'   => $e->getTraceAsString(),
            ]);
            foreach ($createdPaths as $path) {
                if (is_string($path) && $path !== '') {
                    $this->supprimer($path);
                }
            }

            throw $e;
        }
    }

    /**
     * Met à jour un document existant : supprime l'ancien fichier et remplace par le nouveau.
     *
     * @param string $uuidDocument UUID du document à mettre à jour
     * @param UploadedFile $newFile Nouveau fichier
     * @param array $data Données supplémentaires (libelle, updated_by, etc.)
     * @return array Document mis à jour avec les informations du nouveau fichier
     */
    public function updateDocument(string $uuidDocument, UploadedFile $newFile, array $data = []): array
    {
        $document = Document::where('uuid_document', $uuidDocument)->firstOrFail();
        $oldValues = $document->toArray();
        $ancienChemin = $document->chemin;
        $nouveauChemin = null;

        try {
            return DB::transaction(function () use ($document, $ancienChemin, $newFile, $data, $oldValues, &$nouveauChemin) {
                // 1. Traiter le nouveau fichier
                $extension = strtolower($newFile->getClientOriginalExtension());
                $allowed   = config('documents.allowed_extensions', []);

                if (!in_array($extension, $allowed, true)) {
                    throw new \RuntimeException("Extension non autorisée : .{$extension}");
                }

                $resultat = $this->traiter($newFile, $data['source'] ?? $document->source);
                $nouveauChemin = $resultat['chemin_relatif'];

                if (!$nouveauChemin) {
                    throw new \RuntimeException("Échec du traitement du nouveau fichier");
                }

                // 2. Supprimer l'ancien fichier physique
                if ($ancienChemin && $ancienChemin !== $nouveauChemin) {
                    $this->supprimer($ancienChemin);
                    Log::info('[DocumentService] Ancien fichier supprimé', [
                        'uuid_document' => $document->uuid_document,
                        'ancien_chemin' => $ancienChemin,
                    ]);
                }

                // 3. Mettre à jour l'enregistrement en base
                $typeDocument = $this->devinerTypeDocument($resultat['extension'], $resultat['mime_type']);
                $libelle = $data['libelle'] ?? $document->libelle ?? pathinfo($newFile->getClientOriginalName(), PATHINFO_FILENAME);
                $updatedBy = $data['update_by'] ?? $data['updated_by'] ?? null;

                $document->update([
                    'nom_fichier'    => $resultat['nom_stocke'],
                    'libelle'        => $libelle,
                    'chemin'         => $nouveauChemin,
                    'type_document'  => $typeDocument,
                    'taille_fichier' => $resultat['taille'],
                    'mime_type'      => $resultat['mime_type'],
                    'update_by'      => $updatedBy,
                    'updated_at'     => now(),
                ]);

                ActivityLog::log([
                    'user_uuid' => $updatedBy,
                    'action' => 'update',
                    'action_type' => 'crud',
                    'module' => 'documents',
                    'description' => "Remplacement du fichier du document : {$document->libelle}",
                    'resource_type' => 'document',
                    'resource_id' => $document->uuid_document,
                    'old_values' => $oldValues,
                    'new_values' => $document->toArray(),
                    'level' => 'info',
                ]);

                Log::info('[DocumentService] Document mis à jour', [
                    'uuid_document' => $document->uuid_document,
                    'ancien_chemin' => $ancienChemin,
                    'nouveau_chemin' => $nouveauChemin,
                    'nom_fichier' => $resultat['nom_stocke'],
                ]);

                return [
                    'document'       => $document->fresh(),
                    'nom_original'   => $newFile->getClientOriginalName(),
                    'nom_stocke'     => $resultat['nom_stocke'],
                    'extension'      => $resultat['extension'],
                    'mime_type'      => $resultat['mime_type'],
                    'taille'         => $resultat['taille'],
                    'compresse'      => $resultat['compresse'],
                    'dimensions'     => $resultat['dimensions'],
                    'chemin_relatif' => $nouveauChemin,
                    'url_publique'   => $resultat['url_publique'],
                ];
            });
        } catch (\Throwable $e) {
            // En cas d'erreur, supprimer le nouveau fichier si créé
            if ($nouveauChemin && $nouveauChemin !== $ancienChemin) {
                $this->supprimer($nouveauChemin);
            }

            Log::error('[DocumentService] Échec mise à jour document', [
                'uuid_document' => $uuidDocument,
                'erreur' => $e->getMessage(),
            ]);

            throw $e;
        }
    }

    
    /**
     * Traite un fichier : décide s'il faut compresser, stocke, retourne les infos.
     */
    public function traiter(UploadedFile $file, ?string $categorie = null): array
    {
        $extension   = strtolower($file->getClientOriginalExtension());
        $poidsOctets = $file->getSize();
        $poidsKo     = (int) ceil($poidsOctets / 1024);

        [$largeur, $hauteur] = $this->lireDimensions($file);

        $nomUnique = $this->genererNomUnique($file);
        $dossier   = $this->dossierPour($categorie);

        $disque = Storage::disk($this->disk);

        // Création du dossier catégorie/année/mois si nécessaire
        if (!$disque->exists($dossier)) {
            $disque->makeDirectory($dossier, 0755, true, true);
        }

        // Compression des images
        $compresserImage = config('documents.image.enabled')
            && $this->estImageCompressible($extension)
            && $this->doitEtreCompresse($largeur, $hauteur, $poidsKo);

        if ($compresserImage) {
            return $this->compresserImage($file, $nomUnique, $dossier, $largeur, $hauteur, $extension);
        }

        // Compression des PDF
        $compresserPdf = config('documents.pdf.enabled')
            && $extension === 'pdf'
            && $poidsKo >= config('documents.pdf.seuil_poids', 1024);

        if ($compresserPdf) {
            return $this->compresserPdf($file, $nomUnique, $dossier, $extension);
        }

        return $this->copieDirecte($file, $nomUnique, $dossier, $extension, $largeur, $hauteur);
    }

    /**
     * Supprime un fichier du disque (rollback).
     */
    public function supprimer(string $cheminRelatif): bool
    {
        $disque = Storage::disk($this->disk);

        if ($disque->exists($cheminRelatif)) {
            return $disque->delete($cheminRelatif);
        }

        return false;
    }

    /**
     * Devine le type de document à partir de l'extension / mime.
     */
    public function devinerTypeDocument(string $extension, string $mimeType): string
    {
        $extension = strtolower($extension);

        $mapping = [
            'pdf'  => 'pdf',
            'doc'  => 'word',   'docx' => 'word',
            'xls'  => 'excel',  'xlsx' => 'excel', 'csv' => 'csv',
            'ppt'  => 'powerpoint', 'pptx' => 'powerpoint',
            'jpg'  => 'image',  'jpeg' => 'image', 'png' => 'image',
            'gif'  => 'image',  'svg'  => 'image', 'webp' => 'image',
            'zip'  => 'archive', 'rar' => 'archive',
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

    // ========================================================================
    // LOGIQUE DE DÉCISION
    // ========================================================================

    protected function estImageCompressible(string $extension): bool
    {
        $extensions = config('documents.image.extensions', ['jpg', 'jpeg', 'webp']);
        return in_array($extension, $extensions, true);
    }

    protected function doitEtreCompresse(int $largeur, int $hauteur, int $poidsKo): bool
    {
        $maxWidth   = (int) config('documents.image.max_width', 1920);
        $maxHeight  = (int) config('documents.image.max_height', 1920);
        $seuilPoids = (int) config('documents.image.seuil_poids', 500);

        if ($largeur > $maxWidth || $hauteur > $maxHeight) return true;
        if ($poidsKo > $seuilPoids) return true;

        return false;
    }



    // ========================================================================
    // TRAITEMENTS
    // ========================================================================

    protected function compresserImage(
        UploadedFile $file,
        string $nomUnique,
        string $dossierRelatif,
        int $largeurOriginale,
        int $hauteurOriginale,
        string $extension
    ): array {
        try {
            $maxWidth  = (int) config('documents.image.max_width', 1920);
            $maxHeight = (int) config('documents.image.max_height', 1920);
            $quality   = (int) config('documents.image.quality', 85);

            $image = $this->manager->read($file->getRealPath());
            $image->scaleDown(width: $maxWidth, height: $maxHeight);

            $encoded = match ($extension) {
                'jpg', 'jpeg' => $image->toJpeg($quality),
                'webp'        => $image->toWebp($quality),
                default       => throw new \RuntimeException("Format non supporté : {$extension}"),
            };

            $cheminRelatif = $dossierRelatif . '/' . $nomUnique;

            Storage::disk($this->disk)->put($cheminRelatif, (string) $encoded);

            $nouvellesDims = $this->lireDimensionsDepuisContenu((string) $encoded);
            $tailleFinale  = Storage::disk($this->disk)->size($cheminRelatif);

            Log::info('[DocumentService] Image compressée', [
                'nom_original'   => $file->getClientOriginalName(),
                'nom_stocke'     => $nomUnique,
                'poids_avant_ko' => (int) ceil($file->getSize() / 1024),
                'poids_apres_ko' => (int) ceil($tailleFinale / 1024),
                'dimensions'     => "{$largeurOriginale}x{$hauteurOriginale} → {$nouvellesDims['width']}x{$nouvellesDims['height']}",
            ]);

            return [
                'chemin_relatif' => $cheminRelatif,
                'url_publique'   => $this->construireUrlPublique($cheminRelatif),
                'nom_stocke'     => $nomUnique,
                'taille'         => $tailleFinale,
                'mime_type'      => $this->mimeDepuisExtension($extension),
                'extension'      => $extension,
                'compresse'      => true,
                'dimensions'     => $nouvellesDims,
            ];
        } catch (\Throwable $e) {
            Log::error('[DocumentService] Échec compression → fallback', [
                'nom_original' => $file->getClientOriginalName(),
                'erreur'       => $e->getMessage(),
            ]);

            return $this->copieDirecte($file, $nomUnique, $dossierRelatif, $extension, $largeurOriginale, $hauteurOriginale);
        }
    }

    /**
     * Compresse un fichier PDF
     */
    protected function compresserPdf(
        UploadedFile $file,
        string $nomUnique,
        string $dossierRelatif,
        string $extension
    ): array {
        $pdfCompressor = new \App\Services\PdfCompressor();
        $inputPath = $file->getRealPath();
        $outputPath = sys_get_temp_dir() . '/' . $nomUnique . '_compressed.pdf';
        $seuilKo = config('documents.pdf.seuil_poids', 1024);

        try {
            $result = $pdfCompressor->compress($inputPath, $outputPath, $seuilKo);

            if ($result['success'] && $result['compressed']) {
                // Upload du PDF compressé
                $cheminRelatif = $dossierRelatif . '/' . $nomUnique;
                Storage::disk($this->disk)->put($cheminRelatif, file_get_contents($outputPath));
                $tailleFinale = Storage::disk($this->disk)->size($cheminRelatif);

                Log::info('[DocumentService] PDF compressé', [
                    'nom_original'   => $file->getClientOriginalName(),
                    'nom_stocke'     => $nomUnique,
                    'poids_avant_ko' => (int) ceil($result['original_size'] / 1024),
                    'poids_apres_ko' => (int) ceil($tailleFinale / 1024),
                    'gain_percent'   => $result['gain_percent'] ?? 0,
                ]);

                // Nettoyer le fichier temporaire
                @unlink($outputPath);

                return [
                    'chemin_relatif' => $cheminRelatif,
                    'url_publique'   => $this->construireUrlPublique($cheminRelatif),
                    'nom_stocke'     => $nomUnique,
                    'taille'         => $tailleFinale,
                    'mime_type'      => $this->mimeDepuisExtension($extension),
                    'extension'      => $extension,
                    'compresse'      => true,
                    'dimensions'     => null,
                ];
            } else {
                // Compression non effectuée (fichier sous le seuil ou compression inefficace)
                Log::info('[DocumentService] PDF non compressé', [
                    'nom_original' => $file->getClientOriginalName(),
                    'raison'       => $result['reason'] ?? 'Compression non efficace',
                ]);

                @unlink($outputPath);
            }
        } catch (\Throwable $e) {
            Log::error('[DocumentService] Échec compression PDF → fallback', [
                'nom_original' => $file->getClientOriginalName(),
                'erreur'       => $e->getMessage(),
            ]);

            @unlink($outputPath);
        }

        // Fallback : copie directe
        return $this->copieDirecte($file, $nomUnique, $dossierRelatif, $extension, 0, 0);
    }


    protected function copieDirecte(
        UploadedFile $file,
        string $nomUnique,
        string $dossierRelatif,
        string $extension,
        int $largeur,
        int $hauteur
    ): array {
        $cheminRelatif = $file->storeAs($dossierRelatif, $nomUnique, $this->disk);

        if (!$cheminRelatif) {
            throw new \RuntimeException(
                "Échec du stockage direct dans {$dossierRelatif} (disque: {$this->disk})"
            );
        }

        $taille = Storage::disk($this->disk)->size($cheminRelatif);

        return [
            'chemin_relatif' => $cheminRelatif,
            'url_publique'   => $this->construireUrlPublique($cheminRelatif),
            'nom_stocke'     => $nomUnique,
            'taille'         => $taille,
            'mime_type'      => $file->getMimeType() ?? 'application/octet-stream',
            'extension'      => $extension,
            'compresse'      => false,
            'dimensions'     => ['width' => $largeur, 'height' => $hauteur],
        ];
    }

  


    // ========================================================================
    // UTILITAIRES
    // ========================================================================

    /**
     * Construit le sous-dossier de stockage : CATEGORIE/année/mois.
     */
    protected function dossierPour(?string $categorie = null): string
    {
        return $this->normaliserCategorie($categorie) . '/' . $this->dossierRelatif;
    }

    /**
     * Normalise une catégorie/source en nom de dossier safe :
     * majuscules, A-Z0-9 et tirets uniquement. Vide → dossier par défaut.
     */
    protected function normaliserCategorie(?string $categorie): string
    {
        $cat = strtoupper(trim((string) ($categorie ?? '')));
        $cat = (string) preg_replace('/[^A-Z0-9]+/', '-', $cat);
        $cat = trim($cat, '-');

        return $cat !== '' ? $cat : (string) config('documents.default_folder', 'AUTRES');
    }

    protected function genererNomUnique(UploadedFile $file): string
    {
        $nomOriginal = $file->getClientOriginalName();
        $extension   = strtolower($file->getClientOriginalExtension());
        $slug        = Str::slug(pathinfo($nomOriginal, PATHINFO_FILENAME));

        if (empty($slug)) {
            $slug = 'fichier';
        }

        return $slug . '_' . now()->format('YmdHis') . '.' . $extension;
    }

    protected function lireDimensions(UploadedFile $file): array
    {
        $infos = @getimagesize($file->getRealPath());

        if ($infos === false) {
            return [0, 0];
        }

        return [(int) $infos[0], (int) $infos[1]];
    }

    protected function lireDimensionsDepuisContenu(string $contenu): array
    {
        $infos = @getimagesizefromstring($contenu);

        if ($infos === false) {
            return ['width' => 0, 'height' => 0];
        }

        return ['width' => (int) $infos[0], 'height' => (int) $infos[1]];
    }

    /**
     * Construit l'URL publique à partir du chemin relatif.
     * Utilise APP_URL + url_prefix (déduit de DOC_PATH).
     */
    protected function construireUrlPublique(string $cheminRelatif): string
    {
        $base   = rtrim((string) url('/'), '/');
        $prefix = '/' . trim((string) config('documents.url_prefix', '/docnumerises/PROD'), '/');

        return $base . $prefix . '/' . ltrim($cheminRelatif, '/');
    }

    protected function mimeDepuisExtension(string $extension): string
    {
        return match (strtolower($extension)) {
            'jpg', 'jpeg' => 'image/jpeg',
            'png'         => 'image/png',
            'gif'         => 'image/gif',
            'webp'        => 'image/webp',
            'pdf'         => 'application/pdf',
            'doc'         => 'application/msword',
            'docx'        => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'xls'         => 'application/vnd.ms-excel',
            'xlsx'        => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'csv'         => 'text/csv',
            'ppt'         => 'application/vnd.ms-powerpoint',
            'pptx'        => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
            'txt'         => 'text/plain',
            'zip'         => 'application/zip',
            'rar'         => 'application/vnd.rar',
            default       => 'application/octet-stream',
        };
    }

    protected function creerManager(): ImageManager
    {
        $driver = extension_loaded('imagick')
            ? new ImagickDriver()
            : new GdDriver();

        return new ImageManager($driver);
    }
}