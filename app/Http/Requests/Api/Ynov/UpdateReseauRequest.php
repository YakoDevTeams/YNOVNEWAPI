<?php
// app/Http/Requests/Api/Ynov/UpdateReseauRequest.php
namespace App\Http\Requests\Api\Ynov;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateReseauRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('reseaux.modifier') ?? false;
    }

    public function rules(): array
    {
        $reseau = $this->route('reseau');
        $uuid = $reseau ? $reseau->uuid_reseau : null;

        return [
            // 'code' => ['sometimes', 'string', 'max:55', Rule::unique('reseaux', 'code')->ignore($uuid, 'uuid_reseau')],
            'libelle' => ['sometimes', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'code_branche' => ['nullable', 'string', 'max:50'],
            'partner_uuid' => ['nullable', 'exists:partners,uuid_partner'],
            'email' => ['nullable', 'email', 'max:100'],
            'telephone' => ['nullable', 'string', 'max:25'],
            'status' => ['nullable', 'string', Rule::in(['actif', 'inactif'])],
        ];
    }

    public function messages(): array
    {
        return [
            'libelle.required' => 'Le libellé du réseau est requis.',
            'libelle.max' => 'Le libellé du réseau doit avoir au maximum 255 caractères.',
            'description.max' => 'La description du réseau doit avoir au maximum 255 caractères.',
            'code_branche.max' => 'Le code de la branche doit avoir au maximum 50 caractères.',
            'partner_uuid.exists' => 'Le partenaire spécifié n\'existe pas.',
            'email.email' => 'L\'adresse e-mail doit être valide.',
            'status.in' => 'Le statut doit être soit "actif" soit "inactif".',
        ];
    }
}