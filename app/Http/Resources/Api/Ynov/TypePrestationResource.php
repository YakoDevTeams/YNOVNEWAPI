<?php

namespace App\Http\Resources\Api\Ynov;

use App\Models\Api\Ynov\parameter\DocumentRequis;
use App\Models\Api\Ynov\parameter\Partner;
use App\Models\Api\Ynov\parameter\Produit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TypePrestationResource extends JsonResource
{
    /**
     * Cache par requête pour éviter les N+1 sur partner/produit/document_requis.
     */
    private static array $lookupCache = [
        'partners' => [],
        'produits' => [],
        'documents' => [],
    ];

    public function toArray(Request $request): array
    {
        $association = $this->resolveAssociation();

        return [
            'uuid_type_prestation' => $this->uuid_type_prestation,
            'code' => $this->code,
            'libelle' => $association['display_label'] ?? $this->libelle,
            'display_label' => $association['display_label'] ?? $this->libelle,
            'description' => $this->description,
            'category_uuid' => $this->category_uuid,
            'impact' => $this->impact,
            'impact_label' => $this->getImpactLabel(),
            'delai_traitement' => $this->delai_traitement,
            'status' => $this->status,

            'category' => $this->whenLoaded('category', function () {
                $category = $this->category;

                return $category ? [
                    'uuid' => $category->uuid_category_type_prestations,
                    'uuid_category_type_prestations' => $category->uuid_category_type_prestations,
                    'code' => $category->code,
                    'libelle' => $category->libelle,
                    'description' => $category->description,
                    'status' => $category->status,
                ] : null;
            }),

            // 'produits' => $this->whenLoaded('produits'),

            'partner_uuid' => $association['partner_uuid'] ?? null,
            'produit_uuid' => $association['produit_uuid'] ?? null,

            'partner' => $this->formatPartner(
                $association['partner'] ?? null,
                $association['partner_uuid'] ?? null
            ),

            'produit' => $this->formatProduit(
                $association['produit'] ?? null,
                $association['produit_uuid'] ?? null
            ),

            'document_requis' => $this->resolveDocuments(
                $association['document_requis'] ?? []
            ),

            'created_at' => $this->created_at?->format('Y-m-d H:i:s'),
            'updated_at' => $this->updated_at?->format('Y-m-d H:i:s'),
            'deleted_at' => $this->deleted_at?->format('Y-m-d H:i:s'),
        ];
    }

    /**
     * Association produit_prestation pertinente pour ce type :
     * - contexte belongsToMany (pivot) : la ligne pivot elle-même ;
     * - sinon : la config du partenaire demandé (?partner_uuid=),
     *   à défaut la config globale (partner_uuid NULL), à défaut la première.
     */
    private function resolveAssociation(): array
    {
        if ($this->pivot !== null) {
            return [
                'partner_uuid' => $this->pivot->partner_uuid,
                'produit_uuid' => $this->pivot->produit_uuid ?? null,
                'document_requis' => json_decode($this->pivot->document_requis ?? '[]', true) ?: [],
                'display_label' => $this->pivot->display_label,
            ];
        }

        if (!$this->relationLoaded('produitPrestations')) {
            return [];
        }

        $partnerUuid = request()->query('partner_uuid');
        $associations = $this->produitPrestations;

        $association = $partnerUuid
            ? $associations->firstWhere('partner_uuid', $partnerUuid)
                ?? $associations->firstWhere('partner_uuid', null)
            : $associations->firstWhere('partner_uuid', null)
                ?? $associations->first();

        if (!$association) {
            return [];
        }

        return [
            'partner_uuid' => $association->partner_uuid,
            'produit_uuid' => $association->produit_uuid,
            'document_requis' => $association->document_requis ?? [],
            'display_label' => $association->display_label,
            'partner' => $association->partner,
            'produit' => $association->produit,
        ];
    }

    private function formatPartner($partner, ?string $partnerUuid): ?array
    {
        $partner ??= $partnerUuid ? $this->findPartner($partnerUuid) : null;

        return $partner ? [
            'uuid_partner' => $partner->uuid_partner,
            'code' => $partner->code,
            'designation' => $partner->designation,
        ] : null;
    }

    private function formatProduit($produit, ?string $produitUuid): ?array
    {
        $produit ??= $produitUuid ? $this->findProduit($produitUuid) : null;

        return $produit ? [
            'uuid_produit' => $produit->uuid_produit,
            'code' => $produit->code,
            'libelle' => $produit->libelle,
        ] : null;
    }

    private function findPartner(string $partnerUuid): ?Partner
    {
        if (!array_key_exists($partnerUuid, static::$lookupCache['partners'])) {
            static::$lookupCache['partners'][$partnerUuid] = Partner::query()
                ->where('uuid_partner', $partnerUuid)
                ->first(['uuid_partner', 'code', 'designation']);
        }

        return static::$lookupCache['partners'][$partnerUuid];
    }

    private function findProduit(string $produitUuid): ?Produit
    {
        if (!array_key_exists($produitUuid, static::$lookupCache['produits'])) {
            static::$lookupCache['produits'][$produitUuid] = Produit::query()
                ->where('uuid_produit', $produitUuid)
                ->first(['uuid_produit', 'code', 'libelle']);
        }

        return static::$lookupCache['produits'][$produitUuid];
    }

    /**
     * Résout les UUID de documents requis en informations légères,
     * avec cache partagé entre les items d'une même collection.
     */
    private function resolveDocuments(array $uuids): array
    {
        $uuids = array_values(array_unique(array_filter($uuids)));

        if (empty($uuids)) {
            return [];
        }

        $missing = array_diff($uuids, array_keys(static::$lookupCache['documents']));

        if (!empty($missing)) {
            DocumentRequis::query()
                ->whereIn('uuid_document_requis', $missing)
                ->actif()
                ->get(['uuid_document_requis', 'code', 'libelle'])
                ->each(function ($document) {
                    static::$lookupCache['documents'][$document->uuid_document_requis] = [
                        'uuid_document_requis' => $document->uuid_document_requis,
                        'code' => $document->code,
                        'libelle' => $document->libelle,
                    ];
                });
        }

        return collect($uuids)
            ->map(fn ($uuid) => static::$lookupCache['documents'][$uuid] ?? null)
            ->filter()
            ->values()
            ->all();
    }
}
