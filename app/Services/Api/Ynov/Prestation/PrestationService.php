<?php
// app/Services/Api/Ynov/Prestation/PrestationService.php

namespace App\Services\Api\Ynov\Prestation;

use App\Http\Resources\Api\Ynov\TypePrestationResource;
use App\Models\Api\Ynov\parameter\ActivityLog;
use App\Models\Api\Ynov\parameter\CategoryTypePrestation;
use App\Models\Api\Ynov\parameter\GroupNotif;
use App\Models\Api\Ynov\parameter\Produit;
use App\Models\Api\Ynov\parameter\ProduitPrestation;
use App\Models\Api\Ynov\parameter\TypePrestation;
use App\Models\Api\Ynov\parameter\User;
use App\Models\Api\Ynov\Prestation;
use App\Services\Api\Ynov\Documents\DocumentService;
use App\Services\Api\Ynov\NotificationService;
use App\Services\Api\Ynov\Prestation\PrestationRoutingService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PrestationService
{
     public function __construct(
        private PrestationRoutingService $routingService,
        private NotificationService $notificationService
    ) {}
    /**
     * Créer une catégorie de prestation
     */
    public function createCategory(array $data, string $creatorUuid): CategoryTypePrestation
    {
        return DB::transaction(function () use ($data, $creatorUuid) {
            // Vérifier si le code existe déjà
            if (isset($data['code']) && CategoryTypePrestation::where('code', $data['code'])->exists()) {
                throw ValidationException::withMessages([
                    'code' => ['Ce code est déjà utilisé.']
                ]);
            }

            $category = CategoryTypePrestation::create([
                'uuid_category_type_prestations' => (string) Str::uuid(),
                'code' => $data['code'] ?? Str::slug($data['libelle'], '_'),
                'libelle' => $data['libelle'],
                'description' => $data['description'] ?? null,
                'status' => $data['status'] ?? 'actif',
                'created_by' => $creatorUuid,
            ]);

            ActivityLog::log([
                'user_uuid' => $creatorUuid,
                'action' => 'create',
                'action_type' => 'crud',
                'module' => 'category_type_prestations',
                'description' => "Création de la catégorie de prestation : {$category->libelle}",
                'resource_type' => 'category_type_prestation',
                'resource_id' => $category->uuid_category_type_prestations,
                'new_values' => $category->toArray(),
                'level' => 'info',
            ]);

            return $category;
        });
    }

    /**
     * Mettre à jour une catégorie
     */
    public function updateCategory(CategoryTypePrestation $category, array $data, string $updaterUuid): CategoryTypePrestation
    {
        return DB::transaction(function () use ($category, $data, $updaterUuid) {
            // Vérifier si le code existe déjà (pour une autre catégorie)
            if (isset($data['code']) && 
                CategoryTypePrestation::where('code', $data['code'])
                    ->where('uuid_category_type_prestations', '!=', $category->uuid_category_type_prestations)
                    ->exists()) {
                throw ValidationException::withMessages([
                    'code' => ['Ce code est déjà utilisé.']
                ]);
            }

            $oldValues = $category->toArray();

            $category->update([
                'code' => $data['code'] ?? $category->code,
                'libelle' => $data['libelle'] ?? $category->libelle,
                'description' => $data['description'] ?? $category->description,
                'status' => $data['status'] ?? $category->status,
                'updated_by' => $updaterUuid,
            ]);

            ActivityLog::log([
                'user_uuid' => $updaterUuid,
                'action' => 'update',
                'action_type' => 'crud',
                'module' => 'category_type_prestations',
                'description' => "Mise à jour de la catégorie : {$category->libelle}",
                'resource_type' => 'category_type_prestation',
                'resource_id' => $category->uuid_category_type_prestations,
                'old_values' => $oldValues,
                'new_values' => $category->toArray(),
                'level' => 'info',
            ]);

            return $category->fresh();
        });
    }

    /**
     * Supprimer une catégorie
     */
    public function deleteCategory(CategoryTypePrestation $category, string $deleterUuid): void
    {
        // Vérifier si la catégorie contient des types de prestations
        if ($category->typePrestations()->count() > 0) {
            throw new \RuntimeException('Cette catégorie contient des types de prestations et ne peut pas être supprimée.');
        }

        $category->update([
            'status' => 'inactif',
            'deleted_by' => $deleterUuid,
        ]);

        $category->delete();

        ActivityLog::log([
            'user_uuid' => $deleterUuid,
            'action' => 'delete',
            'action_type' => 'crud',
            'module' => 'category_type_prestations',
            'description' => "Suppression de la catégorie : {$category->libelle}",
            'resource_type' => 'category_type_prestation',
            'resource_id' => $category->uuid_category_type_prestations,
            'level' => 'warning',
        ]);
    }

    /**
     * Créer un type de prestation
     */
    public function createTypePrestation(array $data, string $creatorUuid): TypePrestation
    {
        return DB::transaction(function () use ($data, $creatorUuid) {
            // Vérifier si le code existe déjà
            if (isset($data['code']) && TypePrestation::where('code', $data['code'])->exists()) {
                throw ValidationException::withMessages([
                    'code' => ['Ce code est déjà utilisé.']
                ]);
            }

            $typePrestation = TypePrestation::create([
                'uuid_type_prestation' => (string) Str::uuid(),
                'code' => $data['code'] ?? Str::slug($data['libelle'], '_'),
                'libelle' => $data['libelle'],
                'description' => $data['description'] ?? null,
                'category_uuid' => $data['category_uuid'],
                'impact' => $data['impact'] ?? TypePrestation::IMPACT_NON_SORTIE_PORTEFEUILLE,
                'delai_traitement' => $data['delai_traitement'] ?? null,
                'status' => $data['status'] ?? 'actif',
                'created_by' => $creatorUuid,
            ]);

            ActivityLog::log([
                'user_uuid' => $creatorUuid,
                'action' => 'create',
                'action_type' => 'crud',
                'module' => 'type_prestations',
                'description' => "Création du type de prestation : {$typePrestation->libelle}",
                'resource_type' => 'type_prestation',
                'resource_id' => $typePrestation->uuid_type_prestation,
                'new_values' => $typePrestation->toArray(),
                'level' => 'info',
            ]);

            return $typePrestation;
        });
    }

    /**
     * Mettre à jour un type de prestation
     */
    public function updateTypePrestation(TypePrestation $typePrestation, array $data, string $updaterUuid): TypePrestation
    {
        return DB::transaction(function () use ($typePrestation, $data, $updaterUuid) {
            // Vérifier si le code existe déjà (pour un autre type)
            if (isset($data['code']) && 
                TypePrestation::where('code', $data['code'])
                    ->where('uuid_type_prestation', '!=', $typePrestation->uuid_type_prestation)
                    ->exists()) {
                throw ValidationException::withMessages([
                    'code' => ['Ce code est déjà utilisé.']
                ]);
            }

            $oldValues = $typePrestation->toArray();

            $typePrestation->update([
                'code' => $data['code'] ?? $typePrestation->code,
                'libelle' => $data['libelle'] ?? $typePrestation->libelle,
                'description' => $data['description'] ?? $typePrestation->description,
                'category_uuid' => $data['category_uuid'] ?? $typePrestation->category_uuid,
                'impact' => $data['impact'] ?? $typePrestation->impact,
                'delai_traitement' => $data['delai_traitement'] ?? $typePrestation->delai_traitement,
                'status' => $data['status'] ?? $typePrestation->status,
                'updated_by' => $updaterUuid,
            ]);

            ActivityLog::log([
                'user_uuid' => $updaterUuid,
                'action' => 'update',
                'action_type' => 'crud',
                'module' => 'type_prestations',
                'description' => "Mise à jour du type de prestation : {$typePrestation->libelle}",
                'resource_type' => 'type_prestation',
                'resource_id' => $typePrestation->uuid_type_prestation,
                'old_values' => $oldValues,
                'new_values' => $typePrestation->toArray(),
                'level' => 'info',
            ]);

            return $typePrestation->fresh();
        });
    }

    /**
     * Supprimer un type de prestation
     */
    public function deleteTypePrestation(TypePrestation $typePrestation, string $deleterUuid): void
    {
        // Vérifier si le type de prestation est associé à des produits
        if ($typePrestation->produits()->count() > 0) {
            throw new \RuntimeException('Ce type de prestation est associé à des produits et ne peut pas être supprimé.');
        }

        $typePrestation->update([
            'status' => 'inactif',
            'deleted_by' => $deleterUuid,
        ]);

        $typePrestation->delete();

        ActivityLog::log([
            'user_uuid' => $deleterUuid,
            'action' => 'delete',
            'action_type' => 'crud',
            'module' => 'type_prestations',
            'description' => "Suppression du type de prestation : {$typePrestation->libelle}",
            'resource_type' => 'type_prestation',
            'resource_id' => $typePrestation->uuid_type_prestation,
            'level' => 'warning',
        ]);
    }

    /**
     * Associer une ou plusieurs prestations à un produit
     */
    public function assignPrestations(Produit $produit, array $data, string $creatorUuid): array
    {
        return DB::transaction(function () use ($produit, $data, $creatorUuid) {
            $associations = [];
            $prestationUuids = $data['type_prestation_uuids'] ?? [];
            $produitType = $produit->typeProduit->libelle ?? null;
            $status = $data['status'] ?? 'actif';
            $partnerUuid = $data['partner_uuid'] ?? null;
            $documentRequis = $data['document_requis'] ?? null;
            $displayLabel = $data['display_label'] ?? null;

            if (empty($prestationUuids)) {
                throw new \RuntimeException('Aucune prestation sélectionnée.');
            }

            // Récupérer tous les types de prestations en une seule requête
            $typePrestations = TypePrestation::whereIn('uuid_type_prestation', $prestationUuids)
                ->where('status', 'actif')
                ->get()
                ->keyBy('uuid_type_prestation');

            // Vérifier que toutes les prestations existent
            $missing = array_diff($prestationUuids, $typePrestations->keys()->toArray());
            if (!empty($missing)) {
                throw new \RuntimeException('Certaines prestations sélectionnées n\'existent pas ou sont inactives.');
            }

            // Récupérer les associations déjà existantes pour ce partenaire
            $existingAssociations = ProduitPrestation::where('produit_uuid', $produit->uuid_produit)
                ->whereIn('type_prestation_uuid', $prestationUuids)
                ->forPartner($partnerUuid)
                ->pluck('type_prestation_uuid')
                ->toArray();

            $existingUuids = [];

            foreach ($typePrestations as $uuid => $typePrestation) {
                // Vérifier si l'association existe déjà pour ce partenaire
                if (in_array($uuid, $existingAssociations)) {
                    $existingUuids[] = $uuid;
                    continue;
                }

                $association = ProduitPrestation::create([
                    'uuid_product_prestation' => (string) Str::uuid(),
                    'produit_uuid' => $produit->uuid_produit,
                    'produit_type' => $produitType,
                    'type_prestation_uuid' => $uuid,
                    'partner_uuid' => $partnerUuid,
                    'document_requis' => is_array($documentRequis) ? array_values($documentRequis) : null,
                    'display_label' => $displayLabel,
                    'status' => $status,
                    'created_by' => $creatorUuid,
                ]);

                $associations[] = $association;

                ActivityLog::log([
                    'user_uuid' => $creatorUuid,
                    'action' => 'assign',
                    'action_type' => 'crud',
                    'module' => 'produit_prestations',
                    'description' => "Association de la prestation {$typePrestation->libelle} au produit {$produit->libelle}",
                    'resource_type' => 'produit_prestation',
                    'resource_id' => $association->uuid_product_prestation,
                    'new_values' => $association->toArray(),
                    'level' => 'info',
                ]);
            }

            // Si des prestations étaient déjà associées, les retourner dans le message
            if (!empty($existingUuids) && empty($associations)) {
                throw new \RuntimeException('Toutes les prestations sélectionnées sont déjà associées à ce produit.');
            }

            return [
                'associations' => $associations,
                'already_assigned' => $existingUuids,
                'assigned_count' => count($associations),
                'skipped_count' => count($existingUuids),
            ];
        });
    }

    /**
     * Associer une seule prestation à un produit (méthode existante)
     */
    public function assignPrestation(Produit $produit, TypePrestation $typePrestation, array $data, string $creatorUuid): ProduitPrestation
    {
        return DB::transaction(function () use ($produit, $typePrestation, $data, $creatorUuid) {
            $partnerUuid = $data['partner_uuid'] ?? null;

            // Vérifier si l'association existe déjà pour ce partenaire
            $existing = ProduitPrestation::where('produit_uuid', $produit->uuid_produit)
                ->where('type_prestation_uuid', $typePrestation->uuid_type_prestation)
                ->forPartner($partnerUuid)
                ->first();

            if ($existing) {
                throw new \RuntimeException('Cette prestation est déjà associée à ce produit pour ce partenaire.');
            }

            $association = ProduitPrestation::create([
                'uuid_product_prestation' => (string) Str::uuid(),
                'produit_uuid' => $produit->uuid_produit,
                'produit_type' => $produit->typeProduit->libelle ?? null,
                'type_prestation_uuid' => $typePrestation->uuid_type_prestation,
                'partner_uuid' => $partnerUuid,
                'document_requis' => isset($data['document_requis']) && is_array($data['document_requis'])
                    ? array_values($data['document_requis'])
                    : null,
                'display_label' => $data['display_label'] ?? null,
                'status' => $data['status'] ?? 'actif',
                'created_by' => $creatorUuid,
            ]);

            ActivityLog::log([
                'user_uuid' => $creatorUuid,
                'action' => 'assign',
                'action_type' => 'crud',
                'module' => 'produit_prestations',
                'description' => "Association de la prestation {$typePrestation->libelle} au produit {$produit->libelle}",
                'resource_type' => 'produit_prestation',
                'resource_id' => $association->uuid_product_prestation,
                'new_values' => $association->toArray(),
                'level' => 'info',
            ]);

            return $association;
        });
    }

    /**
     * Mettre à jour la configuration d'une association produit/prestation
     * (partenaire, documents requis, libellé d'affichage)
     */
    public function updateAssociation(ProduitPrestation $association, array $data, string $updaterUuid): ProduitPrestation
    {
        return DB::transaction(function () use ($association, $data, $updaterUuid) {
            $oldValues = $association->toArray();

            $partnerUuid = array_key_exists('partner_uuid', $data)
                ? $data['partner_uuid']
                : $association->partner_uuid;

            // Vérifier l'unicité sur le triplet (produit, type, partenaire)
            if ($partnerUuid !== $association->partner_uuid) {
                $conflict = ProduitPrestation::where('produit_uuid', $association->produit_uuid)
                    ->where('type_prestation_uuid', $association->type_prestation_uuid)
                    ->forPartner($partnerUuid)
                    ->where('uuid_product_prestation', '!=', $association->uuid_product_prestation)
                    ->exists();

                if ($conflict) {
                    throw new \RuntimeException('Une configuration existe déjà pour ce partenaire.');
                }
            }

            $association->update([
                'partner_uuid' => $partnerUuid,
                'document_requis' => array_key_exists('document_requis', $data)
                    ? (is_array($data['document_requis']) ? array_values($data['document_requis']) : null)
                    : $association->document_requis,
                'display_label' => array_key_exists('display_label', $data)
                    ? $data['display_label']
                    : $association->display_label,
                'status' => $data['status'] ?? $association->status,
                'updated_by' => $updaterUuid,
            ]);

            ActivityLog::log([
                'user_uuid' => $updaterUuid,
                'action' => 'update',
                'action_type' => 'crud',
                'module' => 'produit_prestations',
                'description' => "Mise à jour de l'association prestation/produit",
                'resource_type' => 'produit_prestation',
                'resource_id' => $association->uuid_product_prestation,
                'old_values' => $oldValues,
                'new_values' => $association->toArray(),
                'level' => 'info',
            ]);

            return $association->fresh();
        });
    }

    /**
     * Retirer une prestation d'un produit
     */
    public function removePrestation(ProduitPrestation $association, string $removerUuid): void
    {
        $association->update([
            'status' => 'inactif',
            'deleted_by' => $removerUuid,
        ]);

        $association->delete();

        ActivityLog::log([
            'user_uuid' => $removerUuid,
            'action' => 'remove',
            'action_type' => 'crud',
            'module' => 'produit_prestations',
            'description' => "Retrait de la prestation du produit",
            'resource_type' => 'produit_prestation',
            'resource_id' => $association->uuid_product_prestation,
            'level' => 'info',
        ]);
    }

    /**
     * Récupérer les catégories avec leurs types de prestations
     */
    public function getCategoriesWithTypes(array $filters = [], int $perPage = 20)
    {
        $query = CategoryTypePrestation::with(['typePrestations' => function ($q) {
            $q->where('status', 'actif')
                ->orderBy('libelle', 'DESC')
                ->with(['produitPrestations.partner', 'produitPrestations.produit']);
            // $q->where('status', 'actif')->orderBy('libelle');
        }]);

        if (isset($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (isset($filters['search'])) {
            $query->search($filters['search']);
        }

        return $query->orderBy('libelle')->paginate($perPage);
    }

    /**
     * Récupérer les types de prestations disponibles pour un produit
     */
    public function getAvailableTypesForProduit(string $produitUuid, array $filters = [])
    {
        $partnerUuid = $filters['partner_uuid'] ?? null;

        $query = TypePrestation::whereDoesntHave('produits', function ($q) use ($produitUuid, $partnerUuid) {
            $q->where('produit_uuid', $produitUuid);

            // Avec un partenaire : ne masquer que les configs exactes de ce partenaire
            // (une config globale ou d'un autre partenaire n'empêche pas la création d'une config spécifique)
            if ($partnerUuid !== null) {
                $q->where('produit_prestations.partner_uuid', $partnerUuid);
            }
        })->where('status', 'actif');

        if (isset($filters['category_uuid'])) {
            $query->where('category_uuid', $filters['category_uuid']);
        }

        if (isset($filters['search'])) {
            $query->search($filters['search']);
        }

        return $query->orderBy('libelle')->get();
    }

    /**
     * Statistiques des prestations
     */
    public function getStats(): array
    {
        return [
            'categories_total' => CategoryTypePrestation::count(),
            'categories_active' => CategoryTypePrestation::active()->count(),
            'types_total' => TypePrestation::count(),
            'types_active' => TypePrestation::active()->count(),
            'associations_total' => ProduitPrestation::count(),
            'associations_active' => ProduitPrestation::active()->count(),
        ];
    }

    /**
     * Liste des prestations
     */
    public function getPrestations(array $filters = [], int $perPage = 20)
    {
        $query = Prestation::with([
            'client',
            'typePrestation.category',
            'rdv',
            'gestionnaire',
            'partner',
            'documents',
            'traiterPar',
        ]);

        $user = $filters['user'] ?? null;

        if ($user && method_exists($user, 'hasRole') && $user->hasRole('gestionnaire_accueil')) {
        
            $query->where('created_by', $user->uuid_user)->orWhere('status', 'inacheve');
        }

        if (isset($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (isset($filters['client_uuid'])) {
            $query->where('client_uuid', $filters['client_uuid']);
        }

        if (isset($filters['type_prestation_uuid'])) {
            $query->where('type_prestation_uuid', $filters['type_prestation_uuid']);
        }

        if (isset($filters['gestionnaire_uuid'])) {
            $query->where('gestionnaire_uuid', $filters['gestionnaire_uuid']);
        }

        if (isset($filters['partner_uuid'])) {
            $query->where('partner_uuid', $filters['partner_uuid']);
        }

        if (isset($filters['is_migrated'])) {
            $query->where('is_migrated', (bool) $filters['is_migrated']);
        }

        if (isset($filters['search'])) {
            $query->search($filters['search']);
        }

        // Filtrer par date spécifique
        if (isset($filters['date'])) {
            $query->whereDate('created_at', $filters['date']);
        }

        // Filtrer par plage de dates
        if (isset($filters['date_debut'])) {
            $query->whereDate('created_at', '>=', $filters['date_debut']);
        }

        if (isset($filters['date_fin'])) {
            $query->whereDate('created_at', '<=', $filters['date_fin']);
        }

        // Filtrer par type de motif si spécifié
        if (isset($filters['motif_type'])) {
            $motifType = $filters['motif_type'];
            $query->whereJsonContains('motif_traitement', [$motifType]);
        }

        // Filtrer par présence de motifs (non vide)
        if (isset($filters['has_motifs']) && $filters['has_motifs']) {
            $query->whereNotNull('motif_traitement')->where('motif_traitement', '!=', '[]');
        }

        // Filtrer par absence de motifs
        if (isset($filters['has_motifs']) && !$filters['has_motifs']) {
            $query->whereNull('motif_traitement')->orWhere('motif_traitement', '[]');
        }

        // Filtrer par motifs automatiques uniquement
        if (isset($filters['automatic_only']) && $filters['automatic_only']) {
            $query->whereJsonContains('motif_traitement', 'automatique');
        }

        // Filtrer par motifs manuels uniquement (sans automatique)
        if (isset($filters['manual_only']) && $filters['manual_only']) {
            $query->whereJsonLength('motif_traitement', '>', 0)
                  ->whereJsonDoesntContain('motif_traitement', 'automatique');
        }

        // Gestion du tri
        $sortBy = $filters['sort_by'] ?? 'created_at';
        $sortOrder = $filters['sort_order'] ?? 'desc';

        // Validation du champ de tri
        $allowedSortFields = ['created_at', 'date_transmission', 'date_traitement', 'status', 'code'];
        if (!in_array($sortBy, $allowedSortFields)) {
            $sortBy = 'created_at';
        }

        // Validation de l'ordre de tri
        if (!in_array($sortOrder, ['asc', 'desc'])) {
            $sortOrder = 'desc';
        }

        return $query->orderBy($sortBy, $sortOrder)->paginate($perPage);
    }

    /**
     * Trouver une prestation par UUID
     */
    public function findPrestation(string $uuid): Prestation
    {
        return Prestation::with([
            'client',
            'typePrestation.category',
            'rdv',
            'gestionnaire',
            'partner',
            'documents',
            'traiterPar',
        ])->where('uuid_prestation', $uuid)->firstOrFail();
    }

    /**
     * Sauvegarder les documents d'une prestation.
     */
    public function savePrestationDocuments(Prestation $prestation, array $data, string $creatorUuid): void
    {
        $documents = $data['documents'] ?? [];

        if (empty($documents)) {
            return;
        }

        $documentService = app(DocumentService::class);

        $payload = [
            'reference_uuid' => $prestation->uuid_prestation,
            'source' => 'E-PRESTATION',
            'created_by' => $creatorUuid,
            'documents' => $documents,
            'type_document' => $data['type_document'] ?? null,
            'libelle' => $data['libelle'] ?? null,
        ];

        $documentService->createDocument($payload);
    }

    /**
     * Créer ou mettre à jour une prestation
     */
    public function createPrestation(array $data, string $creatorUuid): array
    {
        $assignation = null;
        $prestationData = null;
        $isUpdate = !empty($data['prestation_uuid']);

        DB::transaction(function () use ($data, $creatorUuid, &$assignation, &$prestationData, $isUpdate) {
            if ($isUpdate) {
                // Mode mise à jour
                $prestation = Prestation::where('uuid_prestation', $data['prestation_uuid'])->firstOrFail();
                
                $oldValues = $prestation->toArray();
                
                $prestation->update([
                    'client_uuid' => $data['client_uuid'] ?? $prestation->client_uuid,
                    'type_prestation_uuid' => $data['type_prestation_uuid'] ?? $prestation->type_prestation_uuid,
                    'id_contrat' => $data['id_contrat'] ?? $prestation->id_contrat,
                    'rdv_uuid' => $data['rdv_uuid'] ?? $prestation->rdv_uuid,
                    'montant' => isset($data['montant']) ? (float) $data['montant'] : $prestation->montant,
                    'mode_paiement' => $data['mode_paiement'] ?? $prestation->mode_paiement,
                    'operateur_mobile' => $data['operateur_mobile'] ?? $prestation->operateur_mobile,
                    'tel_paiement_1' => $data['tel_paiement_1'] ?? $prestation->tel_paiement_1,
                    'tel_paiement_2' => $data['tel_paiement_2'] ?? $prestation->tel_paiement_2,
                    'code_banque' => $data['code_banque'] ?? $prestation->code_banque,
                    'code_guichet' => $data['code_guichet'] ?? $prestation->code_guichet,
                    'numero_compte' => $data['numero_compte'] ?? $prestation->numero_compte,
                    'cle_rib' => $data['cle_rib'] ?? $prestation->cle_rib,
                    'ville_declaration' => $data['ville_declaration'] ?? $prestation->ville_declaration,
                    'partner_uuid' => $data['partner_uuid'] ?? $prestation->partner_uuid,
                    'status' => $data['status'] ?? $prestation->status,
                    'notes' => $data['notes'] ?? $prestation->notes,
                    'updated_by' => $creatorUuid,
                ]);

                if (!empty($data['documents'] ?? [])) {
                    $this->savePrestationDocuments($prestation, $data, $creatorUuid);
                }

                ActivityLog::log([
                    'user_uuid' => $creatorUuid,
                    'action' => 'update',
                    'action_type' => 'crud',
                    'module' => 'prestations',
                    'description' => "Mise à jour de la prestation {$prestation->code}",
                    'resource_type' => 'prestation',
                    'resource_id' => $prestation->uuid_prestation,
                    'old_values' => $oldValues,
                    'new_values' => $prestation->toArray(),
                    'level' => 'info',
                ]);

                // Notification au client
                $this->notificationService->create([
                    'user_uuid' => $prestation->client_uuid,
                    'group_notif_uuid' => $this->getPrestationGroupUuid(),
                    'title' => '📋 Prestation mise à jour. Code : ' . $prestation->code,
                    'body' => "Votre prestation N° {$prestation->code} a été mise à jour avec succès.",
                    'type' => 'PRESTATION',
                    'metadata' => [
                        'prestation_uuid' => $prestation->uuid_prestation,
                        'prestation_code' => $prestation->code,
                        'action' => 'update',
                    ],
                    'channel' => 'database',
                    'created_by' => $creatorUuid,
                ]);

                $code = 'PRESTATION_UPDATED';
                $message = 'Prestation mise à jour avec succès. Code : ' . $prestation->code;

            } else {
                // Mode création
                $prestation = Prestation::create([
                    'uuid_prestation' => (string) Str::uuid(),
                    'code' => RefgenerateCode(Prestation::class, 'PREST-', 'code'),
                    'client_uuid' => $data['client_uuid'] ?? $creatorUuid,
                    'type_prestation_uuid' => $data['type_prestation_uuid'],
                    'id_contrat' => $data['id_contrat'],
                    'rdv_uuid' => $data['rdv_uuid'] ?? null,
                    'montant' => (float) $data['montant'] ?? 0,
                    'mode_paiement' => $data['mode_paiement'] ?? null,
                    'operateur_mobile' => $data['operateur_mobile'] ?? null,
                    'tel_paiement_1' => $data['tel_paiement_1'] ?? null,
                    'tel_paiement_2' => $data['tel_paiement_2'] ?? null,
                    'code_banque' => $data['code_banque'] ?? null,
                    'code_guichet' => $data['code_guichet'] ?? null,
                    'numero_compte' => $data['numero_compte'] ?? null,
                    'cle_rib' => $data['cle_rib'] ?? null,
                    'ville_declaration' => $data['ville_declaration'] ?? null,
                    'partner_uuid' => $data['partner_uuid'] ?? null,
                    'status' => $data['status'] ?? 'en_attente',
                    'notes' => $data['notes'] ?? null,
                    'created_by' => $creatorUuid,
                ]);

                if (!empty($data['documents'] ?? [])) {
                    $this->savePrestationDocuments($prestation, $data, $creatorUuid);
                }

                ActivityLog::log([
                    'user_uuid' => $creatorUuid,
                    'action' => 'create',
                    'action_type' => 'crud',
                    'module' => 'prestations',
                    'description' => "Création de la prestation {$prestation->code} pour le client {$prestation->client_uuid}",
                    'resource_type' => 'prestation',
                    'resource_id' => $prestation->uuid_prestation,
                    'new_values' => $prestation->toArray(),
                    'level' => 'info',
                ]);

                // Notification au client
                $this->notificationService->create([
                    'user_uuid' => $prestation->client_uuid,
                    'group_notif_uuid' => $this->getPrestationGroupUuid(),
                    'title' => '📋 Nouvelle prestation créée. Code : ' . $prestation->code,
                    'body' => "Votre prestation N° {$prestation->code} a été créée avec succès. Elle est en attente de validation. Vous allez recevoir un message de confirmation après validation.",
                    'type' => 'PRESTATION',
                    'metadata' => [
                        'prestation_uuid' => $prestation->uuid_prestation,
                        'prestation_code' => $prestation->code,
                        'action' => 'creation',
                    ],
                    'channel' => 'database',
                    'created_by' => $creatorUuid,
                ]);

                $code = 'PRESTATION_CREATED';
                $message = 'Prestation créée avec succès. Code : ' . $prestation->code;
            }

            $prestationData = $prestation->load([
                'client',
                'typePrestation.category',
                'rdv',
                'gestionnaire',
                'partner',
                'documents',
            ]);

            DB::afterCommit(function () use ($prestation, &$assignation) {
                $assignation = $this->routingService->assignerAutomatiquement($prestation);
            });

            return [
                'success' => true,
                'code' => $code,
                'message' => $message,
                'data' => $prestationData,
                'assignation_automatique' => null,
            ];
        });

        return [
            'success' => true,
            'code' => $isUpdate ? 'PRESTATION_UPDATED' : 'PRESTATION_CREATED',
            'message' => $isUpdate ? 'Prestation mise à jour avec succès.' : 'Prestation créée avec succès.',
            'data' => $prestationData ?? null,
            'assignation_automatique' => $assignation,
        ];
    }

    /**
     * Mettre à jour une prestation
     */
    public function updatePrestation(Prestation $prestation, array $data, string $updaterUuid): Prestation
    {
        return DB::transaction(function () use ($prestation, $data, $updaterUuid) {
            $oldValues = $prestation->toArray();

            $prestation->update(array_merge($data, [
                'updated_by' => $updaterUuid,
            ]));

            ActivityLog::log([
                'user_uuid' => $updaterUuid,
                'action' => 'update',
                'action_type' => 'crud',
                'module' => 'prestations',
                'description' => "Mise à jour de la prestation {$prestation->code}",
                'resource_type' => 'prestation',
                'resource_id' => $prestation->uuid_prestation,
                'old_values' => $oldValues,
                'new_values' => $prestation->toArray(),
                'level' => 'info',
            ]);

            return $prestation->fresh()->load([
                'client',
                'typePrestation.category',
                'rdv',
                'gestionnaire',
                'partner',
                'documents',
            ]);
        });
    }

    /**
     * Supprimer une prestation
     */
    public function deletePrestation(Prestation $prestation, string $deleterUuid): void
    {
        DB::transaction(function () use ($prestation, $deleterUuid) {
            $oldValues = $prestation->toArray();

            $prestation->update([
                'deleted_by' => $deleterUuid,
            ]);

            $prestation->delete();

            ActivityLog::log([
                'user_uuid' => $deleterUuid,
                'action' => 'delete',
                'action_type' => 'crud',
                'module' => 'prestations',
                'description' => "Suppression de la prestation {$prestation->code}",
                'resource_type' => 'prestation',
                'resource_id' => $prestation->uuid_prestation,
                'old_values' => $oldValues,
                'level' => 'warning',
            ]);
        });
    }

    /**
     * Statistiques des prestations
     */
    public function getPrestationStats(): array
    {
        return [
            'total' => Prestation::count(),
            'inacheve' => Prestation::where('status', 'inacheve')->count(),
            'en_attente' => Prestation::where('status', 'en_attente')->count(),
            'transmis' => Prestation::where('status', 'transmis')->count(),
            'accepte' => Prestation::where('status', 'accepte')->count(),
            'rejete' => Prestation::where('status', 'rejete')->count(),
            'annule' => Prestation::where('status', 'annule')->count(),
            'migrated' => Prestation::where('is_migrated', true)->count(),
            'not_migrated' => Prestation::where('is_migrated', false)->count(),
        ];
    }

    /**
     * Récupérer tous les gestionnaires avec le rôle gestionnaire_prestation
     */
    public function getGestionnairesPrestation(): array
    {
        $gestionnaires = User::whereHas('role', function ($query) {
            $query->where('code', 'gestionnaire_prestation');
        })
        ->with(['details', 'agences'])
        ->where('status', 'actif')
        ->get()
        ->map(function ($gestionnaire) {
            return [
                'uuid_user' => $gestionnaire->uuid_user,
                'login' => $gestionnaire->login,
                'email' => $gestionnaire->email,
                'nom' => $gestionnaire->details?->nom,
                'prenoms' => $gestionnaire->details?->prenoms,
                'full_name' => trim(($gestionnaire->details?->nom ?? '') . ' ' . ($gestionnaire->details?->prenoms ?? '')),
                'mobile' => $gestionnaire->details?->mobile_1 ?? $gestionnaire->details?->mobile_2 ?? null,
                'agences' => $gestionnaire->agences->map(function ($agence) {
                    return [
                        'uuid_agence' => $agence->uuid_agence,
                        'code' => $agence->code,
                        'libelle' => $agence->libelle,
                        'ville' => $agence->ville,
                    ];
                }),
            ];
        });

        return $gestionnaires->toArray();
    }

    /**
     * Calculer le montant maximum disponible pour une prestation (15% du cumul des cotisations à terme)
     */
    public function calculateMaximumAmount(int $idContrat): array
    {
        $encaissementService = new \App\Services\EncaissementBisService();
        $contratData = $encaissementService->getContrat($idContrat);

        if (!$contratData['success']) {
            return [
                'success' => false,
                'code' => $contratData['code'] ?? 'CONTRACT_ERROR',
                'message' => $contratData['message'] ?? 'Erreur lors de la récupération du contrat',
                'montant_max' => 0,
            ];
        }

        $details = $contratData['data']['details'][0] ?? null;
        if (!$details) {
            return [
                'success' => false,
                'code' => 'CONTRACT_DETAILS_ERROR',
                'message' => 'Détails du contrat non disponibles',
                'montant_max' => 0,
            ];
        }

        $montantMax = $details['montantMaxSouhaitePrestation'] ?? 0;

        return [
            'success' => true,
            'code' => 'MAX_AMOUNT_CALCULATED',
            'message' => 'Montant maximum calculé avec succès',
            'montant_max' => (float) $montantMax,
            'details' => [
                'cumul_cotisation_terme' => $details['CumulCotisationTerme'] ?? 0,
                'duree_cotisation_mois' => $details['DureeCotisationMois'] ?? 0,
                'prime' => $details['TotalPrime'] ?? 0,
                'periodicite' => $details['periodicite'] ?? null,
            ],
        ];
    }

    /**
     * Récupérer les motifs de prestations pour un produit avec le montant maximum
     */
    public function getMotifsWithMaxAmount(string $codeProduit, int $idContrat, ?string $categoryUuid = null): array
    {
        $produit = Produit::where('code', $codeProduit)->first();
        if (!$produit) {
            return [
                'success' => false,
                'code' => 'PRODUCT_NOT_FOUND',
                'message' => 'Produit non trouvé',
                'motifs' => [],
                'montant_max' => 0,
            ];
        }

        // Calculer le montant maximum
        $maxAmountData = $this->calculateMaximumAmount($idContrat);

        // Construire la requête pour les motifs
        $query = $produit->typePrestations()
            ->wherePivot('status', 'actif')
            ->where('type_prestations.status', 'actif')
            ->with('category')
            ->orderBy('type_prestations.libelle');

        // Filtrer par catégorie si spécifié
        if ($categoryUuid !== null) {
            $query->where('type_prestations.category_uuid', $categoryUuid);
        }

        $prestations = $query->get();

        // Séparer les motifs TECH et les autres
        $motifsTech = [];
        $autresMotifs = [];

        foreach ($prestations as $prestation) {
            $motifData = (new TypePrestationResource($prestation))->toArray(request());

            // Si la catégorie est TECH, l'ajouter directement dans motifsTech
            if ($prestation->category && $prestation->category->code === 'TECH') {
                $motifsTech[] = $motifData;
            } else {
                // Sinon, l'ajouter dans autresMotifs
                $autresMotifs[] = $motifData;
            }
        }

        // Construire le résultat
        $result = $motifsTech;

        // Ajouter la section "Autres motifs" si elle contient des éléments
        if (!empty($autresMotifs)) {
            $result[] = [
                'uuid_type_prestation' => 'autre',
                'code' => 'autre',
                'libelle' => 'Autres motifs',
                'impact' => 0,
                'impact_label' => 'Autres motifs',
                'description' => "Motifs de prestations pour demander une modification, une correction, un ajout etc... sur vos informations personnelles, de votre contrat et bien d'autres ...",
                'category' => [
                    'uuid' =>  'autre',
                    'code' => 'autre',
                    'libelle' => 'Autres categries de motifs',
                ],
                'motifs' => $autresMotifs,
            ];
        }

        return [
            'success' => true,
            'code' => 'MOTIFS_WITH_MAX_AMOUNT',
            'message' => 'Motifs récupérés avec montant maximum',
            'motifs' => $result,
            'montant_max' => $maxAmountData['montant_max'] ?? 0,
            'details_montant' => $maxAmountData['details'] ?? [],
        ];
    }

    /**
     * Vérifier si un motif de prestation nécessite une prise de rendez-vous
     */
    public function checkMotifRequiresAppointment(string $typePrestationUuid): array
    {
        $typePrestation = TypePrestation::where('uuid_type_prestation', $typePrestationUuid)
            ->where('status', 'actif')
            ->first();

        if (!$typePrestation) {
            return [
                'success' => false,
                'code' => 'MOTIF_NOT_FOUND',
                'message' => 'Motif de prestation non trouvé',
                'requires_appointment' => false,
            ];
        }

        $requiresAppointment = $typePrestation->impact === TypePrestation::IMPACT_SORTIE_PORTEFEUILLE;

        return [
            'success' => true,
            'code' => 'MOTIF_CHECKED',
            'message' => $requiresAppointment 
                ? 'Ce motif nécessite une prise de rendez-vous' 
                : 'Ce motif ne nécessite pas de prise de rendez-vous',
            'requires_appointment' => $requiresAppointment,
            'impact' => $typePrestation->impact,
            'impact_label' => $typePrestation->getImpactLabel(),
        ];
    }

    /**
     * Vérifier l'éligibilité d'une prestation selon les règles métier
     */
    public function checkPrestationEligibility(string $codeProduit, int $idContrat, string $typePrestationUuid): array
    {
        // Récupérer les données du contrat
        $encaissementService = new \App\Services\EncaissementBisService();
        $contratData = $encaissementService->getContrat($idContrat);

        if (!$contratData['success']) {
            return [
                'success' => false,
                'code' => $contratData['code'] ?? 'CONTRACT_ERROR',
                'message' => $contratData['message'] ?? 'Erreur lors de la récupération du contrat',
                'eligible' => false,
                'blocking_reason' => 'Impossible de vérifier le contrat',
            ];
        }

        $details = $contratData['data']['details'][0] ?? null;
        if (!$details) {
            return [
                'success' => false,
                'code' => 'CONTRACT_DETAILS_ERROR',
                'message' => 'Détails du contrat non disponibles',
                'eligible' => false,
                'blocking_reason' => 'Détails du contrat non disponibles',
            ];
        }

        // Récupérer le type de prestation
        $typePrestation = TypePrestation::where('uuid_type_prestation', $typePrestationUuid)
            ->where('status', 'actif')
            ->first();

        if (!$typePrestation) {
            return [
                'success' => false,
                'code' => 'TYPE_PRESTATION_NOT_FOUND',
                'message' => 'Type de prestation non trouvé',
                'eligible' => false,
                'blocking_reason' => 'Type de prestation non trouvé',
            ];
        }

        // Calculer les variables préalables
        $NbrencConfirmer = $details['NbreEncaissment'] ?? 0;
        $periodicite = $details['periodicite'] ?? null;
        $DureeCotisationAns = $details['DureeCotisationAns'] ?? 0;
        $prime = (float) ($details['TotalPrime'] ?? 0);
        $TotalEncaissement = (float) ($details['TotalEncaissement'] ?? 0);

        // Conversion de la périodicité en durée attendue
        $DureeCotisationMois = $DureeCotisationAns * 12;
        switch ($periodicite) {
            case "M":
                $Duree = $DureeCotisationMois;
                break;
            case "T":
                $Duree = $DureeCotisationMois / 3;
                break;
            case "S":
                $Duree = $DureeCotisationMois / 6;
                break;
            case "A":
                $Duree = $DureeCotisationMois / 12;
                break;
            case "U":
                $Duree = $NbrencConfirmer;
                break;
            default:
                $Duree = 0;
                break;
        }

        // Calculer le cumul des cotisations à terme et 15%
        $cumulCotisationTerme = $Duree * $prime;
        $contisationPourcentage = $cumulCotisationTerme * 0.15;

        // Calculer la durée déjà cotisée en années
        $dureeCotisation = 0;
        switch ($periodicite) {
            case "M":
                $dureeCotisation = $NbrencConfirmer / 12;
                break;
            case "T":
                $dureeCotisation = ($NbrencConfirmer * 3) / 12;
                break;
            case "S":
                $dureeCotisation = ($NbrencConfirmer * 6) / 12;
                break;
            case "A":
                $dureeCotisation = $NbrencConfirmer;
                break;
            case "U":
                $dureeCotisation = $NbrencConfirmer;
                break;
            default:
                $dureeCotisation = 0;
                break;
        }

        // Déterminer la famille du produit
        $familleProduit = $this->getProductFamily($codeProduit);

        // Codes de prestations par famille
        $remboursementCodes = [25, 31, 40, 41, 44, 48];
        $termeCodes = [27, 37];

        // Vérifier le cas particulier impact = 'Autre'
        if ($typePrestation->impact === 'Autre') {
            return [
                'success' => true,
                'code' => 'ELIGIBLE_AUTRE',
                'message' => 'Prestation autorisée (impact Autre)',
                'eligible' => true,
                'blocking_reason' => null,
                'redirect' => true,
                'calculation_details' => [
                    'famille_produit' => $familleProduit,
                    'code_prestation' => $typePrestation->code,
                    'impact' => $typePrestation->impact,
                ],
            ];
        }

        // Règles par famille de produit
        switch ($familleProduit) {
            case 'EPARGNE':
                return $this->checkEpargneEligibility(
                    $typePrestation,
                    $NbrencConfirmer,
                    $TotalEncaissement,
                    $contisationPourcentage,
                    $remboursementCodes
                );

            case 'OBSEQUES_GROUPE_1':
                return $this->checkObsequesGroupe1Eligibility(
                    $typePrestation,
                    $NbrencConfirmer,
                    $DureeCotisationAns,
                    $dureeCotisation,
                    $remboursementCodes,
                    $termeCodes
                );

            case 'OBSEQUES_GROUPE_2':
                return [
                    'success' => true,
                    'code' => 'ELIGIBLE_GROUPE_2',
                    'message' => 'Prestation autorisée (Obsèques groupe 2)',
                    'eligible' => true,
                    'blocking_reason' => null,
                    'calculation_details' => [
                        'famille_produit' => $familleProduit,
                        'code_prestation' => $typePrestation->code,
                        'impact' => $typePrestation->impact,
                    ],
                ];

            default:
                return [
                    'success' => false,
                    'code' => 'UNKNOWN_PRODUCT_FAMILY',
                    'message' => 'Famille de produit non reconnue',
                    'eligible' => false,
                    'blocking_reason' => 'Famille de produit non reconnue',
                ];
        }
    }

    /**
     * Déterminer la famille du produit
     */
    private function getProductFamily(string $codeProduit): string
    {
        $epargneCodes = ['CADENCE', 'DOIHOO', 'CAD_EDUCPLUS', 'PFA_IND'];
        $obsequesGroupe1Codes = ['YKE_2008', 'YKE_2018'];
        $obsequesGroupe2Codes = ['YKS_2008', 'YKS_2018'];

        if (in_array($codeProduit, $epargneCodes)) {
            return 'EPARGNE';
        }

        if (in_array($codeProduit, $obsequesGroupe1Codes)) {
            return 'OBSEQUES_GROUPE_1';
        }

        if (in_array($codeProduit, $obsequesGroupe2Codes)) {
            return 'OBSEQUES_GROUPE_2';
        }

        return 'UNKNOWN';
    }

    /**
     * Vérifier l'éligibilité pour la famille Épargne
     */
    private function checkEpargneEligibility(
        TypePrestation $typePrestation,
        int $NbrencConfirmer,
        float $TotalEncaissement,
        float $contisationPourcentage,
        array $remboursementCodes
    ): array {
        $codePrestation = (int) $typePrestation->code;

        // Famille Remboursement : toujours autorisée
        if (in_array($codePrestation, $remboursementCodes)) {
            return [
                'success' => true,
                'code' => 'ELIGIBLE_REMBOURSEMENT',
                'message' => 'Prestation autorisée (famille Remboursement)',
                'eligible' => true,
                'blocking_reason' => null,
                'calculation_details' => [
                    'famille_produit' => 'EPARGNE',
                    'code_prestation' => $codePrestation,
                    'impact' => $typePrestation->impact,
                    'raison' => 'Famille Remboursement toujours autorisée',
                ],
            ];
        }

        // Rachat total (code 23, impact = 1)
        if ($codePrestation === 23) {
            if ($TotalEncaissement <= $contisationPourcentage) {
                return [
                    'success' => true,
                    'code' => 'NOT_ELIGIBLE_RACHAT_TOTAL',
                    'message' => 'Rachat total bloqué',
                    'eligible' => false,
                    'blocking_reason' => 'Total encaissé inférieur ou égal à 15% du cumul à terme',
                    'calculation_details' => [
                        'famille_produit' => 'EPARGNE',
                        'code_prestation' => $codePrestation,
                        'impact' => $typePrestation->impact,
                        'total_encaisse' => $TotalEncaissement,
                        'seuil_15_pourcent' => $contisationPourcentage,
                    ],
                ];
            }

            return [
                'success' => true,
                'code' => 'ELIGIBLE_RACHAT_TOTAL',
                'message' => 'Rachat total autorisé',
                'eligible' => true,
                'blocking_reason' => null,
                'calculation_details' => [
                    'famille_produit' => 'EPARGNE',
                    'code_prestation' => $codePrestation,
                    'impact' => $typePrestation->impact,
                    'total_encaisse' => $TotalEncaissement,
                    'seuil_15_pourcent' => $contisationPourcentage,
                ],
            ];
        }

        // Toute prestation à impact = 0 hors famille Remboursement
        if ($typePrestation->impact === '0') {
            if ($NbrencConfirmer <= 24) {
                return [
                    'success' => true,
                    'code' => 'NOT_ELIGIBLE_IMPACT_0',
                    'message' => 'Prestation bloquée (impact 0)',
                    'eligible' => false,
                    'blocking_reason' => 'Nombre d\'encaissements confirmés inférieur ou égal à 24',
                    'calculation_details' => [
                        'famille_produit' => 'EPARGNE',
                        'code_prestation' => $codePrestation,
                        'impact' => $typePrestation->impact,
                        'nbre_enc_confirmer' => $NbrencConfirmer,
                        'seuil' => 24,
                    ],
                ];
            }

            return [
                'success' => true,
                'code' => 'ELIGIBLE_IMPACT_0',
                'message' => 'Prestation autorisée (impact 0)',
                'eligible' => true,
                'blocking_reason' => null,
                'calculation_details' => [
                    'famille_produit' => 'EPARGNE',
                    'code_prestation' => $codePrestation,
                    'impact' => $typePrestation->impact,
                    'nbre_enc_confirmer' => $NbrencConfirmer,
                    'seuil' => 24,
                ],
            ];
        }

        // Par défaut, autoriser
        return [
            'success' => true,
            'code' => 'ELIGIBLE_DEFAULT',
            'message' => 'Prestation autorisée',
            'eligible' => true,
            'blocking_reason' => null,
            'calculation_details' => [
                'famille_produit' => 'EPARGNE',
                'code_prestation' => $codePrestation,
                'impact' => $typePrestation->impact,
            ],
        ];
    }

    /**
     * Vérifier l'éligibilité pour la famille Obsèques groupe 1
     */
    private function checkObsequesGroupe1Eligibility(
        TypePrestation $typePrestation,
        int $NbrencConfirmer,
        float $DureeCotisationAns,
        float $dureeCotisation,
        array $remboursementCodes,
        array $termeCodes
    ): array {
        $codePrestation = (int) $typePrestation->code;

        // Famille Remboursement : toujours autorisée
        if (in_array($codePrestation, $remboursementCodes)) {
            return [
                'success' => true,
                'code' => 'ELIGIBLE_REMBOURSEMENT',
                'message' => 'Prestation autorisée (famille Remboursement)',
                'eligible' => true,
                'blocking_reason' => null,
                'calculation_details' => [
                    'famille_produit' => 'OBSEQUES_GROUPE_1',
                    'code_prestation' => $codePrestation,
                    'impact' => $typePrestation->impact,
                    'raison' => 'Famille Remboursement toujours autorisée',
                ],
            ];
        }

        // Renonciation (22) et Résiliation (36) : toujours autorisées
        if (in_array($codePrestation, [22, 36])) {
            return [
                'success' => true,
                'code' => 'ELIGIBLE_RENONCIATION_RESILIATION',
                'message' => 'Prestation autorisée (Renonciation/Résiliation)',
                'eligible' => true,
                'blocking_reason' => null,
                'calculation_details' => [
                    'famille_produit' => 'OBSEQUES_GROUPE_1',
                    'code_prestation' => $codePrestation,
                    'impact' => $typePrestation->impact,
                    'raison' => 'Renonciation/Résiliation toujours autorisées',
                ],
            ];
        }

        // Avance (code 20, impact = 0)
        if ($codePrestation === 20) {
            if ($NbrencConfirmer <= 13) {
                return [
                    'success' => true,
                    'code' => 'NOT_ELIGIBLE_AVANCE',
                    'message' => 'Avance bloquée',
                    'eligible' => false,
                    'blocking_reason' => 'Nombre d\'encaissements confirmés inférieur ou égal à 13',
                    'calculation_details' => [
                        'famille_produit' => 'OBSEQUES_GROUPE_1',
                        'code_prestation' => $codePrestation,
                        'impact' => $typePrestation->impact,
                        'nbre_enc_confirmer' => $NbrencConfirmer,
                        'seuil' => 13,
                    ],
                ];
            }

            return [
                'success' => true,
                'code' => 'ELIGIBLE_AVANCE',
                'message' => 'Avance autorisée',
                'eligible' => true,
                'blocking_reason' => null,
                'calculation_details' => [
                    'famille_produit' => 'OBSEQUES_GROUPE_1',
                    'code_prestation' => $codePrestation,
                    'impact' => $typePrestation->impact,
                    'nbre_enc_confirmer' => $NbrencConfirmer,
                    'seuil' => 13,
                ],
            ];
        }

        // Rachat partiel (code 24, impact = 0)
        if ($codePrestation === 24) {
            if ($DureeCotisationAns >= $dureeCotisation) {
                return [
                    'success' => true,
                    'code' => 'NOT_ELIGIBLE_RACHAT_PARTIEL',
                    'message' => 'Rachat partiel bloqué',
                    'eligible' => false,
                    'blocking_reason' => 'Durée contractuelle supérieure ou égale à la durée déjà cotisée',
                    'calculation_details' => [
                        'famille_produit' => 'OBSEQUES_GROUPE_1',
                        'code_prestation' => $codePrestation,
                        'impact' => $typePrestation->impact,
                        'duree_contractuelle' => $DureeCotisationAns,
                        'duree_cotisee' => $dureeCotisation,
                    ],
                ];
            }

            return [
                'success' => true,
                'code' => 'ELIGIBLE_RACHAT_PARTIEL',
                'message' => 'Rachat partiel autorisé',
                'eligible' => true,
                'blocking_reason' => null,
                'calculation_details' => [
                    'famille_produit' => 'OBSEQUES_GROUPE_1',
                    'code_prestation' => $codePrestation,
                    'impact' => $typePrestation->impact,
                    'duree_contractuelle' => $DureeCotisationAns,
                    'duree_cotisee' => $dureeCotisation,
                ],
            ];
        }

        // Terme (27) et Terme Cotisations YAKO (37)
        if (in_array($codePrestation, $termeCodes)) {
            if ($DureeCotisationAns < $dureeCotisation) {
                return [
                    'success' => true,
                    'code' => 'NOT_ELIGIBLE_TERME',
                    'message' => 'Terme bloqué',
                    'eligible' => false,
                    'blocking_reason' => 'Durée contractuelle inférieure à la durée déjà cotisée',
                    'calculation_details' => [
                        'famille_produit' => 'OBSEQUES_GROUPE_1',
                        'code_prestation' => $codePrestation,
                        'impact' => $typePrestation->impact,
                        'duree_contractuelle' => $DureeCotisationAns,
                        'duree_cotisee' => $dureeCotisation,
                    ],
                ];
            }

            return [
                'success' => true,
                'code' => 'ELIGIBLE_TERME',
                'message' => 'Terme autorisé',
                'eligible' => true,
                'blocking_reason' => null,
                'calculation_details' => [
                    'famille_produit' => 'OBSEQUES_GROUPE_1',
                    'code_prestation' => $codePrestation,
                    'impact' => $typePrestation->impact,
                    'duree_contractuelle' => $DureeCotisationAns,
                    'duree_cotisee' => $dureeCotisation,
                ],
            ];
        }

        // Par défaut, autoriser
        return [
            'success' => true,
            'code' => 'ELIGIBLE_DEFAULT',
            'message' => 'Prestation autorisée',
            'eligible' => true,
            'blocking_reason' => null,
            'calculation_details' => [
                'famille_produit' => 'OBSEQUES_GROUPE_1',
                'code_prestation' => $codePrestation,
                'impact' => $typePrestation->impact,
            ],
        ];
    }

    /**
     * Obtenir l'UUID du groupe de notifications pour les prestations
     */
    private function getPrestationGroupUuid(): ?string
    {
        $group = GroupNotif::where('code', 'prestations')->first();
        return $group?->uuid_group_notif;
    }

}