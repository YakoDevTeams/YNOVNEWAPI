<?php
// app/Http/Requests/Api/Ynov/StoreAgenceRequest.php
namespace App\Http\Requests\Api\Ynov;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAgenceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('agences.creer') ?? false;
    }

    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:55', 'unique:agences,code'],
            'libelle' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'reseau_uuid' => ['nullable', 'exists:reseaux,uuid_reseau'],
            'email' => ['nullable', 'email', 'max:100'],
            'telephone' => ['nullable', 'string', 'max:25'],
            'telephone_2' => ['nullable', 'string', 'max:25'],
            'adresse' => ['nullable', 'string', 'max:255'],
            'code_ville' => ['nullable', 'string', 'max:100', 'exists:villes,codeVille'],
            'quartier' => ['nullable', 'string', 'max:100'],
            'code_postal' => ['nullable', 'string', 'max:20'],
            'code_pays' => ['nullable', 'string', 'max:100', 'exists:pays,codePays'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'photo' => ['nullable', 'string', 'max:255'],
            'photos' => ['nullable', 'array'],
            'photos.*' => ['nullable', 'string', 'max:255'],
            'responsable_uuid' => ['nullable', 'uuid', 'exists:users,uuid_user'],
            'status' => ['nullable', 'string', Rule::in(['actif', 'inactif'])],
            'horaires' => ['nullable', 'array'],
            'horaires.*.jour' => ['required_with:horaires', 'string', Rule::in(['lundi','mardi','mercredi','jeudi','vendredi','samedi','dimanche'])],
            'horaires.*.heure_ouverture' => ['nullable', 'date_format:H:i'],
            'horaires.*.heure_fermeture' => ['nullable', 'date_format:H:i', 'after:heure_ouverture'],
            'horaires.*.heure_ouverture_midi' => ['nullable', 'date_format:H:i', 'after:heure_ouverture'],
            'horaires.*.heure_fermeture_midi' => ['nullable', 'date_format:H:i', 'after:heure_ouverture_midi', 'before:heure_fermeture'],
            'horaires.*.ferme' => ['nullable', 'boolean'],
            'horaires.*.commentaire' => ['nullable', 'string', 'max:255'],
            'horaires.*.capacite_rendez_vous' => ['nullable', 'integer', 'min:0'],
            'horaires.*.rendez_vous_actif' => ['nullable', 'boolean'],

        ];
    }

    public function messages(): array
    {
        return [
            'code.required' => 'Le code est obligatoire.',
            'code.unique' => 'Ce code est déjà utilisé.',
            'libelle.required' => 'Le libellé est obligatoire.',
            'libelle.max' => 'Le libellé doit avoir au maximum 255 caractères.',
            'description.max' => 'La description doit avoir au maximum 255 caractères.',
            'reseau_uuid.exists' => 'Le reseau_uuid fourni n\'existe pas',
            'email.email' => 'L\'email doit être une adresse valide.',
            'latitude.between' => 'La latitude doit être comprise entre -90 et 90.',
            'longitude.between' => 'La longitude doit être comprise entre -180 et 180.',
            'horaires.*.jour.in' => 'Le jour doit être un jour de la semaine valide.',
            'horaires.*.heure_fermeture.after' => 'L\'heure de fermeture doit être après l\'heure d\'ouverture.',
            'horaires.*.heure_fermeture_midi.after' => 'L\'heure de fermeture midi doit être après l\'heure d\'ouverture midi.',
            'horaires.*.heure_fermeture_midi.before' => 'L\'heure de fermeture midi doit être avant l\'heure de fermeture.',
        ];
    }
}