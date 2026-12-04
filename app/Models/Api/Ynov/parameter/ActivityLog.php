<?php
// app/Models/Api/Ynov/parameter/ActivityLog.php (Ajouts)
namespace App\Models\Api\Ynov\parameter;

use App\Models\Api\Ynov\parameter\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class ActivityLog extends Model
{
    use HasFactory;
    
    
    protected $table = 'activity_logs';
    
    public $timestamps = false;

    /**
     * La clé primaire du modèle.
     *
     * @var string
     */
    protected $primaryKey = 'uuid_activity_log';

    /**
     * Le type de la clé primaire.
     *
     * @var string
     */
    protected $keyType = 'string';
    
    protected $fillable = [
        'uuid_activity_log',
        'user_uuid',
        'action',
        'action_type',
        'module',
        'description',
        'resource_type',
        'resource_id',
        'old_values',
        'new_values',
        'metadata',
        'ip_address',
        'user_agent',
        'location',
        'session_id',
        'level',
    ];
    
    protected $casts = [
        'old_values' => 'array',
        'new_values' => 'array',
        'metadata' => 'array',
        'created_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(fn (self $model) => $model->uuid_activity_log ??= (string) Str::uuid());
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_uuid', 'uuid_user');
    }

    /**
     * Charge manuellement la ressource liée selon resource_type
     */
    public function loadResource(): void
    {
        if (!$this->resource_type || !$this->resource_id) {
            return;
        }

        $modelClass = $this->getModelClassFromType($this->resource_type);
        if ($modelClass && class_exists($modelClass)) {
            $this->setRelation('resource', $modelClass::find($this->resource_id));
        }
    }

    private function getModelClassFromType(string $type): ?string
    {
        $map = [
            'user' => \App\Models\Api\Ynov\parameter\User::class,
            'ville' => \App\Models\Api\Ynov\parameter\Ville::class,
            'pays' => \App\Models\Api\Ynov\parameter\Pays::class,
            'profession' => \App\Models\Api\Ynov\parameter\Profession::class,
            'agence' => \App\Models\Api\Ynov\parameter\Agence::class,
            'branche' => \App\Models\Api\Ynov\parameter\Branche::class,
            'bordereau_rdv' => \App\Models\Api\Ynov\BordereauRdv::class,
            'detail_bordereau_rdv' => \App\Models\Api\Ynov\DetailBordereauRdv::class,
            'contrat' => \App\Models\Api\Ynov\Esouscription\Contrat::class,
            'contrat_acteur' => \App\Models\Api\Ynov\Esouscription\ContratActeur::class,
            'acteur' => \App\Models\Api\Ynov\Esouscription\Acteur::class,
            'declaration_sante' => \App\Models\Api\Ynov\Esouscription\DeclarationSante::class,
            'produit' => \App\Models\Api\Ynov\parameter\Produit::class,
            'produit_formule' => \App\Models\Api\Ynov\parameter\ProduitFormule::class,
            'produit_garantie' => \App\Models\Api\Ynov\parameter\ProduitGarantie::class,
            'produit_prestation' => \App\Models\Api\Ynov\parameter\ProduitPrestation::class,
            'prestation' => \App\Models\Api\Ynov\Prestation::class,
            'category_type_prestation' => \App\Models\Api\Ynov\parameter\CategoryTypePrestation::class,
            'type_prestation' => \App\Models\Api\Ynov\parameter\TypePrestation::class,
            'type_produit' => \App\Models\Api\Ynov\parameter\TypeProduit::class,
            'rdv' => \App\Models\Api\Ynov\Rdv::class,
            'signature_request' => \App\Models\Api\Ynov\SignatureRequest::class,
            'jour_ferie' => \App\Models\Api\Ynov\parameter\JourFerie::class,
            'motif_traitement' => \App\Models\Api\Ynov\parameter\MotifTraitement::class,
            'document_requis' => \App\Models\Api\Ynov\parameter\DocumentRequis::class,
            'document' => \App\Models\Api\Ynov\Esouscription\Document::class,
            'faq_category' => \App\Models\Api\Ynov\parameter\FaqCategory::class,
            'faq' => \App\Models\Api\Ynov\parameter\Faq::class,
            'group_notif' => \App\Models\Api\Ynov\parameter\GroupNotif::class,
            'ip-restriction' => \App\Models\Api\Ynov\parameter\IpRestriction::class,
            'partner' => \App\Models\Api\Ynov\parameter\Partner::class,
            'partner_product' => \App\Models\Api\Ynov\parameter\PartnerProduct::class,
            'permission' => \App\Models\Api\Ynov\parameter\Permission::class,
            'permission_group' => \App\Models\Api\Ynov\parameter\PermissionGroup::class,
            'role' => \App\Models\Api\Ynov\parameter\Role::class,
            'reseau' => \App\Models\Api\Ynov\parameter\Reseau::class,
            'reseau_product' => \App\Models\Api\Ynov\parameter\ReseauProduct::class,
            'paiement' => \App\Models\Api\Ynov\Paiement::class,
            'notification' => \App\Models\Api\Ynov\parameter\Notification::class,
        ];

        return $map[$type] ?? null;
    }

    /**
     * Récupère un nom affichable pour la ressource liée
     */
    public function getResourceNameAttribute(): ?string
    {
        if (!$this->relationLoaded('resource') || !$this->resource) {
            return null;
        }

        $resource = $this->resource;

        // Essayer les champs de nom courants
        $nameFields = ['nom', 'libelle', 'login', 'code', 'name', 'title'];
        foreach ($nameFields as $field) {
            if (isset($resource->{$field}) && $resource->{$field}) {
                return $resource->{$field};
            }
        }

        // Fallback sur la clé primaire (UUID)
        return $resource->getKey();
    }
    
    /**
     * Créer un log d'activité
     */
    public static function log(array $data): self
    {
        return self::create(array_merge([
            // 'uuid_activity_log' => Str::uuid(),
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
            'session_id' => session()->getId(),
        ], $data));
    }
    
    /**
     * Log d'une action de création
     */
    public static function logCreate(string $module, string $resourceType, $resourceId, array $data = []): self
    {
        return self::log([
            'action' => 'create',
            'action_type' => 'crud',
            'module' => $module,
            'resource_type' => $resourceType,
            'resource_id' => $resourceId,
            'new_values' => $data,
            'description' => "Création d'un(e) $resourceType",
            'level' => 'info',
        ]);
    }
    
    /**
     * Log d'une action de mise à jour
     */
    public static function logUpdate(string $module, string $resourceType, $resourceId, array $oldValues, array $newValues): self
    {
        return self::log([
            'action' => 'update',
            'action_type' => 'crud',
            'module' => $module,
            'resource_type' => $resourceType,
            'resource_id' => $resourceId,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'description' => "Mise à jour d'un(e) $resourceType",
            'level' => 'info',
        ]);
    }
    
    /**
     * Log d'une action de suppression
     */
    public static function logDelete(string $module, string $resourceType, $resourceId, array $data = []): self
    {
        return self::log([
            'action' => 'delete',
            'action_type' => 'crud',
            'module' => $module,
            'resource_type' => $resourceType,
            'resource_id' => $resourceId,
            'old_values' => $data,
            'description' => "Suppression d'un(e) $resourceType",
            'level' => 'warning',
        ]);
    }
    
    /**
     * Log d'une action de connexion
     */
    public static function logLogin(string $userUuid, bool $success, string $reason = null): self
    {
        return self::log([
            'user_uuid' => $userUuid,
            'action' => $success ? 'login_success' : 'login_failed',
            'action_type' => 'authentication',
            'module' => 'auth',
            'description' => $success ? 'Connexion réussie' : 'Tentative de connexion échouée',
            'level' => $success ? 'info' : 'warning',
            'metadata' => ['reason' => $reason],
        ]);
    }
    
    /**
     * Scope pour les logs d'un module spécifique
     */
    public function scopeModule($query, string $module)
    {
        return $query->where('module', $module);
    }
    
    /**
     * Scope pour les logs d'un niveau spécifique
     */
    public function scopeLevel($query, string $level)
    {
        return $query->where('level', $level);
    }
    
    /**
     * Scope pour les logs d'une action spécifique
     */
    public function scopeAction($query, string $action)
    {
        return $query->where('action', $action);
    }
    
    /**
     * Scope pour les logs des 7 derniers jours
     */
    public function scopeRecent($query, int $days = 7)
    {
        return $query->where('created_at', '>=', now()->subDays($days));
    }
    
    /**
     * Scope pour les logs d'une ressource spécifique
     */
    public function scopeResource($query, string $type, $id = null)
    {
        $query->where('resource_type', $type);
        if ($id) {
            $query->where('resource_id', $id);
        }
        return $query;
    }
}