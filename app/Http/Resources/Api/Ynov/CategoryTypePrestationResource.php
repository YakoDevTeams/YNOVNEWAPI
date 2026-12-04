<?php

namespace App\Http\Resources\Api\Ynov;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CategoryTypePrestationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $typesCount = $this->relationLoaded('typePrestations')
            ? $this->typePrestations->count()
            : $this->types_count;

        return [
            'uuid_category_type_prestations' => $this->uuid_category_type_prestations,
            'code' => $this->code,
            'libelle' => $this->libelle,
            'description' => $this->description,
            'status' => $this->status,

            'type_prestations' => $this->whenLoaded('typePrestations', function () {
                return TypePrestationResource::collection($this->typePrestations);
            }),

            'types_count' => $typesCount,

            'created_at' => $this->created_at?->format('Y-m-d H:i:s'),
            'updated_at' => $this->updated_at?->format('Y-m-d H:i:s'),
            'deleted_at' => $this->deleted_at?->format('Y-m-d H:i:s'),
        ];
    }
}
