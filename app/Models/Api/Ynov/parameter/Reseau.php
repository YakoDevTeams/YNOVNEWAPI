<?php
// app/Models/Api/Ynov/parameter/Reseau.php
namespace App\Models\Api\Ynov\parameter;

use App\Models\Api\Ynov\parameter\Agence;
use App\Models\Api\Ynov\parameter\Branche;
use App\Models\Api\Ynov\parameter\Partner;
use App\Models\Api\Ynov\parameter\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Reseau extends Model
{
    use SoftDeletes;
    
    protected $table = 'reseaux';
    
    protected $primaryKey = 'uuid_reseau';

    protected $keyType = 'string';

    public $incrementing = false;
    
    protected $fillable = [
        'uuid_reseau',
        'code',
        'libelle',
        'description',
        'code_branche',
        'partner_uuid',
        'email',
        'telephone',
        'status',
        'created_by',
        'updated_by',
        'deleted_by',
    ];

    protected static function booted(): void
    {
        static::creating(fn (self $model) => $model->uuid_reseau ??= (string) Str::uuid());
    }

    /**
     * Relation avec le partenaire
     */
    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class, 'partner_uuid', 'uuid_partner');
    }

    /**
     * Relation avec la branche
     */
    public function branche(): BelongsTo
    {
        return $this->belongsTo(Branche::class, 'code_branche', 'CodeCanalDistribution');
    }

    /**
     * Relation avec les agences
     */
    public function agences(): HasMany
    {
        return $this->hasMany(Agence::class, 'reseau_uuid', 'uuid_reseau');
    }

    /**
     * Relation avec les utilisateurs
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'reseau_uuid', 'uuid_reseau');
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
     * Récupérer les agences actives du réseau
     */
    public function activeAgences()
    {
        return $this->agences()->where('status', 'actif');
    }
    
    /**
     * Récupérer les utilisateurs actifs du réseau
     */
    public function activeUsers()
    {
        return $this->users()->where('status', 'actif');
    }
    
    /**
     * Vérifier si le réseau est actif
     */
    public function isActive(): bool
    {
        return $this->status === 'actif';
    }

    public function getReseauStatusLabel(): ?string
    {
        return $this->status ? match ($this->status) {
            'actif' => 'Actif',
            'inactif' => 'Inactif',
            default => $this->status,
        } : null;
    }
    
    /**
     * Obtenir le nombre d'agences
     */
    public function getAgencesCountAttribute(): int
    {
        return $this->agences()->count();
    }
    
    /**
     * Obtenir le nombre d'utilisateurs
     */
    public function getUsersCountAttribute(): int
    {
        return $this->users()->count();
    }
    
    /**
     * Scope pour les réseaux actifs
     */
    public function scopeActive($query)
    {
        return $query->where('status', 'actif');
    }
    
    /**
     * Scope pour un partenaire spécifique
     */
    public function scopeForPartner($query, string $partnerUuid)
    {
        return $query->where('partner_uuid', $partnerUuid);
    }
    
    /**
     * Scope pour une recherche textuelle
     */
    public function scopeSearch($query, string $search)
    {
        return $query->where(function ($q) use ($search) {
            $q->where('libelle', 'LIKE', "%{$search}%")
              ->orWhere('code', 'LIKE', "%{$search}%")
              ->orWhere('code_branche', 'LIKE', "%{$search}%")
                ->orWhere('email', 'LIKE', "%{$search}%")
                ->orWhere('telephone', 'LIKE', "%{$search}%")
                ->orWhere('status', 'LIKE', "%{$search}%")
              ->orWhere('description', 'LIKE', "%{$search}%");
        });
    }
}