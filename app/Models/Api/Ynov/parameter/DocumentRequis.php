<?php

namespace App\Models\Api\Ynov\parameter;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class DocumentRequis extends Model
{
    protected $table = 'documents_requis';

    protected $primaryKey = 'uuid_document_requis';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'uuid_document_requis',
        'code',
        'libelle',
        'description',
        'module',
        'status',
        'created_by',
        'updated_by',
        'deleted_by',
    ];

    protected $casts = [
        'module' => 'array',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $model) {
            $model->uuid_document_requis ??= (string) Str::uuid();
        });
    }

    public function scopeActif($query)
    {
        return $query->where('status', 'actif');
    }

    public function scopeByStatus($query, string $status)
    {
        return $query->where('status', $status);
    }

    public function scopeByModule($query, string $module)
    {
        return $query->whereJsonContains('module', $module);
    }

    public function scopeSearch($query, string $search)
    {
        $search = trim($search);

        if ($search === '') {
            return $query;
        }

        return $query->where(function ($q) use ($search) {
            $q->where('code', 'like', "%{$search}%")
                ->orWhere('libelle', 'like', "%{$search}%")
                ->orWhere('description', 'like', "%{$search}%");
        });
    }
}
