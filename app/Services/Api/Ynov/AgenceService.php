<?php
// app/Services/Api/Ynov/AgenceService.php
namespace App\Services\Api\Ynov;

use App\Models\Api\Ynov\parameter\ActivityLog;
use App\Models\Api\Ynov\parameter\Agence;
use App\Models\Api\Ynov\parameter\AgenceHoraire;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;


class AgenceService
{
    /**
     * Créer une nouvelle agence avec ses horaires
     */
    public function create(array $data, string $creatorUuid): Agence
    {
        return DB::transaction(function () use ($data, $creatorUuid) {
            $uuid = (string) Str::uuid();
            // Créer l'agence
            $agence = Agence::create([
                'uuid_agence' => $uuid,
                'code' => $data['code'],
                'libelle' => $data['libelle'],
                'description' => $data['description'] ?? null,
                'reseau_uuid' => $data['reseau_uuid'] ?? null,
                'email' => $data['email'] ?? null,
                'telephone' => $data['telephone'] ?? null,
                'telephone_2' => $data['telephone_2'] ?? null,
                'adresse' => $data['adresse'] ?? null,
                'code_ville' => $data['code_ville'] ?? null,
                'quartier' => $data['quartier'] ?? null,
                'code_postal' => $data['code_postal'] ?? null,
                'code_pays' => $data['code_pays'] ?? null,
                'latitude' => $data['latitude'] ?? null,
                'longitude' => $data['longitude'] ?? null,
                'photo' => $data['photo'] ?? null,
                'photos' => $data['photos'] ?? null,
                'responsable_uuid' => $data['responsable_uuid'] ?? null,
                'status' => $data['status'] ?? 'actif',
                'created_by' => $creatorUuid,
            ]);

            // garde-fou si un autre code écrase la PK
            if ($agence->uuid_agence !== $uuid) {
                $agence->setAttribute('uuid_agence', $uuid);
            }

            // Créer les horaires
            if (isset($data['horaires']) && !empty($data['horaires'])) {
                $this->syncHoraires($agence, $data['horaires'], $creatorUuid);
            }

            ActivityLog::log([
                'user_uuid' => $creatorUuid,
                'action' => 'create',
                'action_type' => 'crud',
                'module' => 'agences',
                'description' => "Création de l'agence : {$agence->libelle}",
                'resource_type' => 'agence',
                'resource_id' => $agence->uuid_agence,
                'new_values' => $agence->toArray(),
                'level' => 'info',
            ]);

            return $agence->load('horaires');
        });
    }

    /**
     * Mettre à jour une agence et ses horaires
     */
    public function update(Agence $agence, array $data, string $updaterUuid): Agence
    {
        return DB::transaction(function () use ($agence, $data, $updaterUuid) {
            $oldValues = $agence->toArray();
            
            // Mettre à jour l'agence
            $agence->update([
                // 'code' => $data['code'] ?? $agence->code,
                'libelle' => $data['libelle'] ?? $agence->libelle,
                'description' => $data['description'] ?? $agence->description,
                'reseau_uuid' => $data['reseau_uuid'] ?? $agence->reseau_uuid,
                'email' => $data['email'] ?? $agence->email,
                'telephone' => $data['telephone'] ?? $agence->telephone,
                'telephone_2' => $data['telephone_2'] ?? $agence->telephone_2,
                'adresse' => $data['adresse'] ?? $agence->adresse,
                'code_ville' => $data['code_ville'] ?? $agence->code_ville,
                'quartier' => $data['quartier'] ?? $agence->quartier,
                'code_postal' => $data['code_postal'] ?? $agence->code_postal,
                'code_pays' => $data['code_pays'] ?? $agence->code_pays,
                'latitude' => $data['latitude'] ?? $agence->latitude,
                'longitude' => $data['longitude'] ?? $agence->longitude,
                'photo' => $data['photo'] ?? $agence->photo,
                'photos' => $data['photos'] ?? $agence->photos,
                'responsable_uuid' => $data['responsable_uuid'] ?? $agence->responsable_uuid,
                'status' => $data['status'] ?? $agence->status,
                'updated_by' => $updaterUuid,
            ]);

            // Mettre à jour les horaires
            if (isset($data['horaires']) && !empty($data['horaires'])) {
                $this->updateHoraires($agence, $data['horaires'], $updaterUuid);
            }

            ActivityLog::log([
                'user_uuid' => $updaterUuid,
                'action' => 'update',
                'action_type' => 'crud',
                'module' => 'agences',
                'description' => "Mise à jour de l'agence : {$agence->libelle}",
                'resource_type' => 'agence',
                'resource_id' => $agence->uuid_agence,
                'old_values' => $oldValues,
                'new_values' => $agence->toArray(),
                'level' => 'info',
            ]);

            return $agence->fresh('horaires');
        });
    }

    /**
     * Mettre à jour les horaires d'une agence (partiel ou total)
     */
    public function updateHoraires(Agence $agence, array $horaires, string $updaterUuid): void
    {
        foreach ($horaires as $horaireData) {
            // Vérifier que le jour est spécifié
            if (empty($horaireData['jour'])) {
                continue;
            }

            $jour = $horaireData['jour'];

            // Chercher l'horaire existant pour ce jour
            $existingHoraire = AgenceHoraire::where('agence_uuid', $agence->uuid_agence)
                ->where('jour', $jour)
                ->first();

            $data = [
                'jour' => $jour,
                'heure_ouverture' => $horaireData['heure_ouverture'] ?? $existingHoraire?->heure_ouverture ?? null,
                'heure_fermeture' => $horaireData['heure_fermeture'] ?? $existingHoraire?->heure_fermeture ?? null,
                'heure_ouverture_midi' => $horaireData['heure_ouverture_midi'] ?? $existingHoraire?->heure_ouverture_midi ?? null,
                'heure_fermeture_midi' => $horaireData['heure_fermeture_midi'] ?? $existingHoraire?->heure_fermeture_midi ?? null,
                'ferme' => $horaireData['ferme'] ?? $existingHoraire?->ferme ?? false,
                'commentaire' => $horaireData['commentaire'] ?? $existingHoraire?->commentaire ?? null,
                'rendez_vous_actif' => $horaireData['rendez_vous_actif'] ?? $existingHoraire?->rendez_vous_actif ?? false,
                'capacite_rendez_vous' => $horaireData['capacite_rendez_vous'] ?? $existingHoraire?->capacite_rendez_vous ?? 0,
            ];

            if ($existingHoraire) {
                // Mettre à jour l'horaire existant
                $existingHoraire->update($data);
            } else {
                // Créer un nouvel horaire
                AgenceHoraire::create(array_merge($data, [
                    'uuid_horaire' => (string) Str::uuid(),
                    'agence_uuid' => $agence->uuid_agence,
                ]));
            }
        }
    }

    /**
     * Synchroniser complètement les horaires d'une agence (remplacement total)
     */
    public function syncHoraires(Agence $agence, array $horaires, string $creatorUuid): void
    {
        // Supprimer les anciens horaires
        $agence->horaires()->delete();

        // Créer les nouveaux horaires
        foreach ($horaires as $horaire) {
            AgenceHoraire::create([
                'uuid_horaire' => (string) Str::uuid(),
                'agence_uuid' => $agence->uuid_agence,
                'jour' => $horaire['jour'],
                'heure_ouverture' => $horaire['heure_ouverture'] ?? null,
                'heure_fermeture' => $horaire['heure_fermeture'] ?? null,
                'heure_ouverture_midi' => $horaire['heure_ouverture_midi'] ?? null,
                'heure_fermeture_midi' => $horaire['heure_fermeture_midi'] ?? null,
                'ferme' => $horaire['ferme'] ?? false,
                'commentaire' => $horaire['commentaire'] ?? null,
                'rendez_vous_actif' => $horaire['rendez_vous_actif'] ?? false,
                'capacite_rendez_vous' => $horaire['capacite_rendez_vous'] ?? null,
            ]);
        }
    }

    /**
     * Supprimer une agence (soft delete)
     */
    public function delete(Agence $agence, string $deleterUuid): void
    {
        $agence->update([
            'status' => 'inactif',
            'deleted_by' => $deleterUuid,
        ]);
        
        $agence->delete();

        ActivityLog::log([
            'user_uuid' => $deleterUuid,
            'action' => 'delete',
            'action_type' => 'crud',
            'module' => 'agences',
            'description' => "Suppression de l'agence : {$agence->libelle}",
            'resource_type' => 'agence',
            'resource_id' => $agence->uuid_agence,
            'level' => 'warning',
        ]);
    }

    /**
     * Récupérer les agences avec filtres
     */
    public function getAgences(array $filters = [], int $perPage = 20)
    {
        $query = Agence::query()->with([
            'reseau.branche',
            'reseau.partner',
            'horaires',
            'ville',
            'pays',
            'responsable.details',
            'createdBy.details',
            'updatedBy.details',
            'deletedBy.details',
        ]);

        $user = $filters['user'] ?? null;

        if ($user && method_exists($user, 'hasRole') && $user->hasRole('client')) {

            $query->whereHas('reseau', function ($q) {
                $q->whereIn('code_branche', ["INDIV", "AGTGLE", "SAAF"]);
            });

        }
        
        if (isset($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        
        if (isset($filters['reseau_uuid'])) {
            $query->where('reseau_uuid', $filters['reseau_uuid']);
        }

        if (isset($filters['code_branche'])) {
            $query->whereHas('reseau', function ($q) use ($filters) {
                $q->where('code_branche', $filters['code_branche']);
            });
        }
        
        if (isset($filters['ville'])) {
            $query->where('code_ville', 'LIKE', "%{$filters['ville']}%");
        }
        
        if (isset($filters['quartier'])) {
            $query->where('quartier', 'LIKE', "%{$filters['quartier']}%");
        }
        
        if (isset($filters['search'])) {
            $search = $filters['search'];
            $query->where(function ($q) use ($search) {
                $q->where('libelle', 'LIKE', "%{$search}%")
                  ->orWhere('description', 'LIKE', "%{$search}%")
                  ->orWhere('adresse', 'LIKE', "%{$search}%")
                  ->orWhere('code_ville', 'LIKE', "%{$search}%")
                  ->orWhere('quartier', 'LIKE', "%{$search}%");
            });
        }
        
        if (isset($filters['open_now']) && $filters['open_now']) {
            $query->openNow();
        }
        
        if (isset($filters['latitude']) && isset($filters['longitude']) && isset($filters['radius'])) {
            $lat = $filters['latitude'];
            $lng = $filters['longitude'];
            $radius = $filters['radius'] ?? 10;
            
            $query->whereRaw("
                (6371 * acos(
                    cos(radians(?)) 
                    * cos(radians(latitude)) 
                    * cos(radians(longitude) - radians(?)) 
                    + sin(radians(?)) 
                    * sin(radians(latitude))
                )) <= ?
            ", [$lat, $lng, $lat, $radius]);
        }
        
        return $query->orderBy('libelle')->paginate($perPage);
    }
}