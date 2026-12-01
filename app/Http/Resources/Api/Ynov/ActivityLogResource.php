<?php

namespace App\Http\Resources\Api\Ynov;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ActivityLogResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        // Charger manuellement la ressource si elle n'est pas déjà chargée
        if (!$this->relationLoaded('resource')) {
            $this->loadResource();
        }

        return [
            'uuid_activity_log' => $this->uuid_activity_log,
            'user_uuid' => $this->user_uuid,
            'user' => $this->whenLoaded('user', fn () => $this->user ? [
                'uuid_user' => $this->user->uuid_user,
                'login' => $this->user->login,
                'email' => $this->user->email,
                'full_name' => trim(($this->user->details?->nom ?? '') . ' ' . ($this->user->details?->prenoms ?? '')),
            ] : null),
            'action' => $this->action,
            'action_type' => $this->action_type,
            'module' => $this->module,
            'description' => $this->description,
            'resource_type' => $this->resource_type,
            'resource_id' => $this->resource_id,
            'resource' => $this->whenLoaded('resource', fn () => $this->relationLoaded('resource') && $this->resource ? $this->formatResource() : null),
            'old_values' => $this->redact($this->old_values),
            'new_values' => $this->redact($this->new_values),
            'metadata' => $this->redact($this->metadata),
            'ip_address' => $this->ip_address,
            'user_agent' => $this->user_agent,
            'location' => $this->location,
            'level' => $this->level,
            'created_at' => $this->created_at?->toISOString(),
        ];
    }

    private function redact(mixed $value): mixed
    {
        if (!is_array($value)) {
            return $value;
        }

        $sanitized = [];

        foreach ($value as $key => $item) {
            if (is_string($key) && preg_match('/password|token|secret|api.?key|authorization|signature|otp|recovery.?code/i', $key)) {
                $sanitized[$key] = '[REDACTED]';
                continue;
            }

            $sanitized[$key] = $this->redact($item);
        }

        return $sanitized;
    }

    private function formatResource(): array
    {
        // La ressource chargée est accessible via la relation 'resource' du modèle ActivityLog
        $activityLog = $this->resource;
        $type = $this->resource_type;

        // Vérifier si la relation est chargée
        if (!$activityLog->relationLoaded('resource') || !$activityLog->resource) {
            return [
                'type' => $type,
                'id' => $this->resource_id,
                'name' => null,
            ];
        }

        $resource = $activityLog->resource;

        // Essayer d'identifier la clé primaire
        $primaryKey = $resource->getKeyName() ?? 'id';
        $id = $resource->{$primaryKey};

        // Champs de nom par ordre de priorité
        $nameFields = ['libelle', 'MonLibelle', 'nom', 'name', 'login', 'code', 'title', 'prenoms', 'message', 'subject', 'description'];
        $name = null;
        foreach ($nameFields as $field) {
            if (isset($resource->{$field}) && $resource->{$field}) {
                $name = $resource->{$field};
                break;
            }
        }

        // Cas spécifiques par type
        if (!$name) {
            switch ($type) {
                case 'user':
                    $nom = $resource->nom ?? '';
                    $prenoms = $resource->prenoms ?? '';
                    if ($nom || $prenoms) {
                        $name = trim($nom . ' ' . $prenoms);
                    }
                    break;
                case 'ip-restriction':
                    $name = $resource->ip_address ?? null;
                    break;
                case 'notification':
                    $name = $resource->title ?? $resource->message ?? null;
                    break;
                case 'contrat':
                    $name = $resource->id_contrat ?? $resource->numero_police ?? null;
                    break;
                case 'acteur':
                    $nom = $resource->nom ?? '';
                    $prenoms = $resource->prenoms ?? '';
                    if ($nom || $prenoms) {
                        $name = trim($nom . ' ' . $prenoms);
                    }
                    break;
            }
        }

        return [
            'type' => $type,
            'id' => $id,
            'name' => $name,
        ];
    }
}
