<?php

namespace App\Services\Api\Ynov;

use App\Models\Api\Ynov\parameter\ActivityLog;
use App\Models\Api\Ynov\parameter\DocumentRequis;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;
use InvalidArgumentException;

class DocumentRequisService
{
    private const VALID_STATUS = ['actif', 'inactif'];

    public function list(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = DocumentRequis::query();

        if (!empty($filters['search'])) {
            $query->search((string) $filters['search']);
        }

        if (!empty($filters['status'])) {
            $query->where('status', (string) $filters['status']);
        }

        if (!empty($filters['module'])) {
            $module = $filters['module'];

            if (is_string($module)) {
                $query->whereJsonContains('module', $module);
            } elseif (is_array($module)) {
                foreach ($module as $value) {
                    $query->whereJsonContains('module', $value);
                }
            }
        }

        return $query
            ->orderBy('libelle', 'asc')
            ->paginate($perPage);
    }

    public function getActifs(): Collection
    {
        return DocumentRequis::query()
            ->actif()
            ->orderBy('libelle', 'asc')
            ->get();
    }

    public function getByUuid(string $uuid): DocumentRequis
    {
        return DocumentRequis::query()
            ->where('uuid_document_requis', $uuid)
            ->firstOrFail();
    }

    public function create(array $data, ?string $userUuid = null): DocumentRequis
    {
        $validated = $this->validatePayload($data);

        $document = DocumentRequis::query()->create([
            'uuid_document_requis' => (string) Str::uuid(),
            'code' => RefgenerateCode(DocumentRequis::class, 'DOCREQ-', 'code'),
            'libelle' => $validated['libelle'],
            'description' => $validated['description'] ?? null,
            'module' => $validated['module'] ?? [],
            'status' => $validated['status'] ?? 'actif',
            'created_by' => $userUuid,
        ]);

        $this->logActivity($userUuid, 'create', $document);

        return $document;
    }

    public function update(string $uuid, array $data, ?string $userUuid = null): DocumentRequis
    {
        $document = $this->getByUuid($uuid);
        $validated = $this->validatePayload($data, true);
        $oldValues = $document->toArray();

        $document->fill([
            'libelle' => $validated['libelle'] ?? $document->libelle,
            'description' => array_key_exists('description', $validated) ? $validated['description'] : $document->description,
            'module' => $validated['module'] ?? $document->module,
            'status' => $validated['status'] ?? $document->status,
            'updated_by' => $userUuid,
        ]);

        $document->save();

        ActivityLog::log([
            'user_uuid' => $userUuid,
            'action' => 'update',
            'action_type' => 'crud',
            'module' => 'documents_requis',
            'description' => "Mise à jour du document requis {$document->libelle}",
            'resource_type' => 'document_requis',
            'resource_id' => $document->uuid_document_requis,
            'old_values' => $oldValues,
            'new_values' => $document->toArray(),
            'level' => 'info',
        ]);

        return $document->fresh();
    }

    public function toggleStatus(string $uuid, ?string $userUuid = null): DocumentRequis
    {
        $document = $this->getByUuid($uuid);
        $oldValues = $document->toArray();

        $document->status = $document->status === 'actif' ? 'inactif' : 'actif';
        $document->updated_by = $userUuid;
        $document->save();

        ActivityLog::log([
            'user_uuid' => $userUuid,
            'action' => 'toggle_status',
            'action_type' => 'crud',
            'module' => 'documents_requis',
            'description' => "Changement du statut du document requis {$document->libelle}",
            'resource_type' => 'document_requis',
            'resource_id' => $document->uuid_document_requis,
            'old_values' => $oldValues,
            'new_values' => $document->toArray(),
            'level' => 'info',
        ]);

        return $document->fresh();
    }

    public function delete(string $uuid, ?string $userUuid = null): bool
    {
        $document = $this->getByUuid($uuid);
        $oldValues = $document->toArray();

        $document->deleted_by = $userUuid;
        $deleted = (bool) $document->delete();

        if ($deleted) {
            ActivityLog::log([
                'user_uuid' => $userUuid,
                'action' => 'delete',
                'action_type' => 'crud',
                'module' => 'documents_requis',
                'description' => "Suppression du document requis {$document->libelle}",
                'resource_type' => 'document_requis',
                'resource_id' => $document->uuid_document_requis,
                'old_values' => $oldValues,
                'level' => 'warning',
            ]);
        }

        return $deleted;
    }

    private function logActivity(?string $userUuid, string $action, DocumentRequis $document): void
    {
        ActivityLog::log([
            'user_uuid' => $userUuid,
            'action' => $action,
            'action_type' => 'crud',
            'module' => 'documents_requis',
            'description' => ucfirst($action) . " le document requis {$document->libelle}",
            'resource_type' => 'document_requis',
            'resource_id' => $document->uuid_document_requis,
            'new_values' => $document->toArray(),
            'level' => 'info',
        ]);
    }

    private function validatePayload(array $data, bool $isUpdate = false): array
    {
        if (!$isUpdate && empty($data['libelle'] ?? null)) {
            throw new InvalidArgumentException('Le libellé est obligatoire.');
        }

        if (isset($data['libelle']) && trim((string) $data['libelle']) === '') {
            throw new InvalidArgumentException('Le libellé ne peut pas être vide.');
        }

        if (isset($data['status']) && !in_array($data['status'], self::VALID_STATUS, true)) {
            throw new InvalidArgumentException('Le statut doit être actif ou inactif.');
        }

        if (isset($data['module'])) {
            $module = $data['module'];

            if (!is_array($module)) {
                throw new InvalidArgumentException('Le champ module doit être un tableau.');
            }

            $data['module'] = array_values(array_unique(array_filter(array_map('strval', $module))));
        }

        return $data;
    }
}
