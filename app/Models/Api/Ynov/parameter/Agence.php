<?php
// app/Models/Api/Ynov/parameter/Agence.php
namespace App\Models\Api\Ynov\parameter;

use App\Models\Api\Ynov\parameter\AgenceHoraire;
use App\Models\Api\Ynov\parameter\Reseau;
use App\Models\Api\Ynov\parameter\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Agence extends Model
{
    use SoftDeletes, HasFactory;
    
    protected $table = 'agences';
    /**
     * La clé primaire du modèle.
     *
     * @var string
     */
    protected $primaryKey = 'uuid_agence';

    /**
     * Le type de la clé primaire.
     *
     * @var string
     */
    protected $keyType = 'string';

    public $incrementing = false;
    
    protected $fillable = [
        'uuid_agence',
        'code',
        'libelle',
        'description',
        'reseau_uuid',
        'email',
        'telephone',
        'telephone_2',
        'adresse',
        'code_ville',
        'quartier',
        'code_postal',
        'code_pays',
        'latitude',
        'longitude',
        'photo',
        'photos',
        'responsable_uuid',
        'site_web',
        'status',
        'created_by',
        'updated_by',
        'deleted_by',
    ];
    
    protected $casts = [
        'photos' => 'array',
        'latitude' => 'decimal:8',
        'longitude' => 'decimal:8',
    ];

    protected static function booted(): void
    {
        static::creating(fn (self $model) => $model->uuid_agence ??= (string) Str::uuid());
    }

    /**
     * Relation avec le réseau
     */
    public function reseau(): BelongsTo
    {
        return $this->belongsTo(Reseau::class, 'reseau_uuid', 'uuid_reseau');
    }

    /**
     * Relation avec les horaires d'ouverture
     */
    public function horaires(): HasMany
    {
        return $this->hasMany(AgenceHoraire::class, 'agence_uuid', 'uuid_agence');
    }

    /**
     * Relation Many-to-Many avec les utilisateurs
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(
            User::class,
            'user_agences',
            'agence_uuid',
            'user_uuid',
            'uuid_agence',
            'uuid_user'
        )->withPivot([
            'is_primary',
            'is_active',
            'assigned_at',
            'assigned_by',
            'role_uuid',
            'custom_permissions',
            'metadata'
        ])->withTimestamps();
    }

    public function ville(): BelongsTo
    {
        return $this->belongsTo(Ville::class, 'code_ville', 'codeVille');
    }

    /**
     * Relation avec l'utilisateur responsable de l'agence
     */
    public function responsable(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsable_uuid', 'uuid_user');
    }

    /**
     * Relation avec le pays de l'agence
     */
    public function pays(): BelongsTo
    {
        return $this->belongsTo(Pays::class, 'code_pays', 'codePays');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by', 'uuid_user');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by', 'uuid_user');
    }

    public function deletedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by', 'uuid_user');
    }

    /**
     * Libellé de la ville résolu (MonLibelle), sinon le code brut.
     */
    public function getVilleLibelleAttribute(): ?string
    {
        return $this->ville?->MonLibelle ?? $this->code_ville;
    }

    /**
     * Libellé du pays résolu (MonLibelle), sinon le code brut.
     */
    public function getPaysLibelleAttribute(): ?string
    {
        return $this->pays?->MonLibelle ?? $this->code_pays;
    }

    public function getAgenceStatusLabel(): ?string
    {
        return $this->status ? match ($this->status) {
            'actif' => 'Actif',
            'inactif' => 'Inactif',
            default => $this->status,
        } : null;
    }
    
    /**
     * Récupérer les horaires formatés par jour
     */
    public function getHorairesFormatted(): array
    {
        $jours = ['lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi', 'dimanche'];
        $result = [];
        
        foreach ($jours as $jour) {
            $result[$jour] = [
                'jour' => $jour,
                'jour_label' => ucfirst($jour),
                'heure_ouverture' => null,
                'heure_fermeture' => null,
                'heure_ouverture_midi' => null,
                'heure_fermeture_midi' => null,
                'ferme' => true,
                'commentaire' => null,
                'rendez_vous_actif' => false,
                'capacite_rendez_vous' => null,
                'heure_debut_rdv' => null,
                'heure_fin_rdv' => null,
                'duree_rdv_minutes' => 30,
                'plages_rdv' => null,
            ];
        }
        
        foreach ($this->horaires as $horaire) {
            $result[$horaire->jour] = [
                'jour' => $horaire->jour,
                'jour_label' => $horaire->jour_label,
                'heure_ouverture' => $horaire->heure_ouverture ? $horaire->heure_ouverture->format('H:i') : null,
                'heure_fermeture' => $horaire->heure_fermeture ? $horaire->heure_fermeture->format('H:i') : null,
                'heure_ouverture_midi' => $horaire->heure_ouverture_midi ? $horaire->heure_ouverture_midi->format('H:i') : null,
                'heure_fermeture_midi' => $horaire->heure_fermeture_midi ? $horaire->heure_fermeture_midi->format('H:i') : null,
                'ferme' => $horaire->ferme,
                'commentaire' => $horaire->commentaire,
                'rendez_vous_actif' => $horaire->rendez_vous_actif,
                'capacite_rendez_vous' => $horaire->capacite_rendez_vous,
            ];
        }
        
        return $result;
    }

    /**
     * Vérifier si l'agence est ouverte actuellement
     */
    public function isOpen(): bool
    {
        $now = now();
        $jourActuel = strtolower($now->locale('fr')->dayName);
        
        $horaire = $this->horaires()->where('jour', $jourActuel)->first();
        
        if (!$horaire || $horaire->ferme) {
            return false;
        }
        
        $heureActuelle = $now->format('H:i');
        return $horaire->isOpenAt($heureActuelle);
    }

    /**
     * Vérifier si l'agence reçoit sur rendez-vous aujourd'hui
     */
    public function isRdvActifAujourdhui(): bool
    {
        $jourActuel = strtolower(now()->locale('fr')->dayName);
        $horaire = $this->horaires()->where('jour', $jourActuel)->first();
        
        return $horaire && $horaire->isRdvActif();
    }

    public function recoitSurRdv(): bool
    {
        if ($this->relationLoaded('horaires')) {
            return $this->horaires->contains(
                fn (AgenceHoraire $horaire) => $horaire->rendez_vous_actif
            );
        }

        return $this->horaires()
            ->where('rendez_vous_actif', true)
            ->exists();
    }

    /**
     * Récupérer les horaires d'ouverture pour un jour spécifique
     */
    public function getHorairesByJour(string $jour): ?AgenceHoraire
    {
        return $this->horaires()->where('jour', $jour)->first();
    }

    /**
     * Récupérer les horaires d'ouverture pour aujourd'hui
     */
    public function getHorairesAujourdhui(): ?AgenceHoraire
    {
        $jourActuel = strtolower(now()->locale('fr')->dayName);
        return $this->getHorairesByJour($jourActuel);
    }
    
    /**
     * Récupérer les utilisateurs actifs de l'agence
     */
    public function activeUsers()
    {
        return $this->users()->wherePivot('is_active', true);
    }
    
    /**
     * Récupérer les utilisateurs principaux de l'agence
     */
    public function primaryUsers()
    {
        return $this->users()->wherePivot('is_primary', true);
    }
    
    /**
     * Obtenir l'adresse complète
     */
    public function getFullAddressAttribute(): string
    {
        $parts = array_filter([
            $this->adresse,
            $this->quartier,
            $this->ville_libelle,
            $this->code_postal,
            $this->pays_libelle,
        ]);
        
        return implode(', ', $parts);
    }
    
    /**
     * Scope pour les agences actives
     */
    public function scopeActive($query)
    {
        return $query->where('status', 'actif');
    }
    
    /**
     * Scope pour les agences d'un réseau
     */
    public function scopeInReseau($query, string $reseauUuid)
    {
        return $query->where('reseau_uuid', $reseauUuid);
    }
    
    /**
     * Scope pour les agences d'une ville
     */
    public function scopeInVille($query, string $ville)
    {
        return $query->where('code_ville', 'LIKE', "%{$ville}%");
    }
    
    /**
     * Scope pour les agences d'un quartier
     */
    public function scopeInQuartier($query, string $quartier)
    {
        return $query->where('quartier', 'LIKE', "%{$quartier}%");
    }
    
    /**
     * Scope pour les agences ouvertes actuellement
     */
    public function scopeOpenNow($query)
    {
        $now = now();
        $jour = strtolower($now->locale('fr')->dayName);
        $heure = $now->format('H:i');
        
        return $query->whereHas('horaires', function ($q) use ($jour, $heure) {
            $q->where('jour', $jour)
              ->where('ferme', false)
              ->where(function ($sub) use ($heure) {
                  $sub->where(function ($q2) use ($heure) {
                      $q2->whereNull('heure_ouverture_midi')
                         ->whereNull('heure_fermeture_midi')
                         ->where('heure_ouverture', '<=', $heure)
                         ->where('heure_fermeture', '>=', $heure);
                  })
                  ->orWhere(function ($q2) use ($heure) {
                      $q2->whereNotNull('heure_ouverture_midi')
                         ->whereNotNull('heure_fermeture_midi')
                         ->where(function ($q3) use ($heure) {
                             $q3->where('heure_ouverture', '<=', $heure)
                                ->where('heure_ouverture_midi', '>', $heure);
                         })
                         ->orWhere(function ($q3) use ($heure) {
                             $q3->where('heure_fermeture_midi', '<=', $heure)
                                ->where('heure_fermeture', '>=', $heure);
                         });
                  });
              });
        })->where('status', 'actif');
    }
    
    /**
     * Scope pour les agences qui reçoivent sur rendez-vous
     */
    public function scopeWithRdvActif($query)
    {
        return $query->whereHas('horaires', function ($q) {
            $q->where('rendez_vous_actif', true)
              ->where('ferme', false);
        })->where('status', 'actif');
    }
}