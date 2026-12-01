<?php
namespace App\Http\Requests\Api\Ynov;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('users.modifier') ?? false;
    }

    public function rules(): array
    {
        $user = $this->route('uuid_user');
        
        return [
            'email' => ['nullable', 'email', Rule::unique('users', 'email')->ignore($user, 'uuid_user')],
            'login' => ['nullable', 'string', 'max:100', Rule::unique('users', 'login')->ignore($user, 'uuid_user')],
            'role_uuid' => ['nullable', 'exists:roles,uuid_role'],
            'user_type' => ['nullable', Rule::in(['client', 'user_interne', 'user_partner', 'admin', 'super_admin', 'manager_commercial', 'agent_commercial'])],
            'partner_uuid' => ['nullable', 'exists:partners,uuid_partner'],
            'reseau_uuid' => ['nullable', 'exists:reseaux,uuid_reseau'],
            'status' => ['nullable', Rule::in(['actif', 'inactif', 'gele', 'bloque'])],
            'agence_uuids' => ['nullable', 'array'],
            'agence_uuids.*' => ['exists:agences,uuid_agence'],
            'nom' => ['nullable', 'string', 'max:55'],
            'prenoms' => ['nullable', 'string', 'max:255'],
            'fonction' => ['nullable', 'string', 'max:55'],
            'service' => ['nullable', 'string', 'max:100'],
            'departement' => ['nullable', 'string', 'max:100'],
            'mobile_1' => ['nullable', 'string', 'max:25'],
            'mobile_2' => ['nullable', 'string', 'max:25'],
            'email_pro' => ['nullable', 'email', 'max:255'],
            'date_naissance' => ['nullable', 'date'],
            'lieu_naissance' => ['nullable', 'string', 'max:255'],
            'genre' => ['nullable', Rule::in(['M', 'F'])],
            'civilite' => ['nullable', Rule::in(['M.', 'Mme', 'Mlle'])],
            'ville' => ['nullable', 'string', 'max:100'],
            'pays' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function messages(): array
    {
        return [
            'email.unique' => 'L\'adresse e-mail est déjà utilisée par un autre utilisateur.',
            'login.unique' => 'Le login est déjà utilisé par un autre utilisateur.',
            'role_uuid.exists' => 'Le rôle spécifié n\'existe pas.',
            'user_type.in' => 'Le type d\'utilisateur spécifié n\'est pas valide.',
            'partner_uuid.exists' => 'Le partenaire spécifié n\'existe pas.',
            'reseau_uuid.exists' => 'Le réseau spécifié n\'existe pas.',
            'status.in' => 'Le statut spécifié n\'est pas valide.',
            'agence_uuids.array' => 'Les agences doivent être fournies sous forme de tableau.',
            'agence_uuids.*.exists' => 'Une des agences spécifiées n\'existe pas.',
            'nom.max' => 'Le nom ne peut pas dépasser 55 caractères.',
            'prenoms.max' => 'Les prénoms ne peuvent pas dépasser 255 caractères.',
            'fonction.max' => 'La fonction ne peut pas dépasser 55 caractères.',
            'service.max' => 'Le service ne peut pas dépasser 100 caractères.',
            'departement.max' => 'Le département ne peut pas dépasser 100 caractères.',
            'mobile_1.max' => 'Le numéro de mobile 1 ne peut pas dépasser 25 caractères.',
            'mobile_2.max' => 'Le numéro de mobile 2 ne peut pas dépasser 25 caractères.',
            'email_pro.email' => 'L\'adresse e-mail professionnelle doit être une adresse e-mail valide.',
            'email_pro.max' => 'L\'adresse e-mail professionnelle ne peut pas dépasser 255 caractères.',
            'date_naissance.date' => 'La date de naissance doit être une date valide.',
            'lieu_naissance.max' => 'Le lieu de naissance ne peut pas dépasser 255 caractères.',
            'genre.in' => 'Le genre spécifié n\'est pas valide.',
            'civilite.in' => 'La civilité spécifiée n\'est pas valide.',
            'ville.max' => 'La ville ne peut pas dépasser 100 caractères.',
            'pays.max' => 'Le pays ne peut pas dépasser 100 caractères.',
        ];
    }

    protected function prepareForValidation(): void
    {
        // Si une seule agence est fournie via agence_uuid, la convertir en tableau
        if ($this->has('agence_uuid') && !$this->has('agence_uuids')) {
            $this->merge([
                'agence_uuids' => [$this->input('agence_uuid')]
            ]);
        }
    }
}