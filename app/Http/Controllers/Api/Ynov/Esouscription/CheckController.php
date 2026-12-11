<?php

namespace App\Http\Controllers\Api\Ynov\Esouscription;

use App\Http\Controllers\Controller;
use App\Models\Api\Ynov\ArchiveOneci;
use App\Models\Api\Ynov\Esouscription\Acteur;
use App\Models\Api\Ynov\Esouscription\ContratActeur;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

class CheckController extends Controller
{
    private const RNPP_ARCHIVE_FIELDS = [
        'FIRST_NAME' => 'first_name',
        'GENDER' => 'gender',
        'BIRTH_DATE' => 'birth_date',
        'FATHER_FIRST_NAME' => 'father_first_name',
        'FATHER_LAST_NAME' => 'father_last_name',
        'FATHER_BIRTH_DATE' => 'father_birth_date',
        'FATHER_BIRTH_PLACE' => 'father_birth_place',
        'MOTHER_FIRST_NAME' => 'mother_first_name',
        'MOTHER_LAST_NAME' => 'mother_last_name',
        'MOTHER_BIRTH_DATE' => 'mother_birth_date',
        'MOTHER_BIRTH_PLACE' => 'mother_birth_place',
        'RESIDENCE_ADR_1' => 'residence_adr_1',
        'PROFESSION' => 'profession',
        'SIZE' => 'size',
        'NATIONALITY' => 'nationality',
        'CONTACT_PHONE' => 'contact_phone',
        'ID_CARD_ISSUE_PLACE' => 'id_card_issue_place',
        'ID_CARD_NUMBER' => 'id_card_number',
        'ID_CARD_EXPIRY_DATE' => 'id_card_expiry_date',
        'BIRTH_TOWN' => 'birth_town',
        'BIRTH_COUNTRY' => 'birth_country',
        'ID_CARD_ISSUE_DATE' => 'id_card_issue_date',
        'LAST_NAME' => 'last_name',
        'SPOUSE_NAME' => 'spouse_name',
        'RESIDENCE_TOWN' => 'residence_town',
        'FATHER_UIN' => 'father_uin',
        'MOTHER_UIN' => 'mother_uin',
        'RESIDENCE_ADR_2' => 'residence_adr_2',
    ];

    public function getPersonByNni(Request $request)
    {
        $validated = $request->validate([
            'nni' => ['required', 'string'],
        ]);

        try {
            $archive = ArchiveOneci::where('uin', $validated['nni'])->first();

            if ($archive) {
                return response()->json([
                    'success' => true,
                    'code' => 'CHECK_PERSON_BY_NNI_SUCCESS',
                    'message' => 'Personne trouvée avec le NNI ' . $validated['nni'] . '.',
                    'source' => 'archive',
                    'data' => $this->formatArchivedPerson($archive),
                ]);
            }

            $url = rtrim(config('services.rnpp.base_url'), '/')
                . '/api/rnpp/persons/' . rawurlencode($validated['nni']);

            $response = Http::withHeaders([
                'Accept' => 'application/json',
                'X-Api-Key' => config('services.rnpp.api_key'),
            ])
                ->timeout(15)
                ->get($url);

            Log::info('RNPP API status: ' . $response->status());

            $data = $response->json();

            if ($response->status() === 400) {
                return response()->json([
                    'success' => false,
                    'code' => 'CHECK_PERSON_BY_NNI_ERROR',
                    'message' => $data['message'] ?? 'Erreur de validation RNPP',
                ], 400);
            }

            if ($response->failed()) {
                return response()->json([
                    'success' => false,
                    'code' => 'RNPP_API_ERROR',
                    'message' => $data['message'] ?? 'Erreur API RNPP',
                ], $response->status());
            }

            if (is_array($data)) {
                $this->archivePerson($validated['nni'], $data);
            }

            return response()->json([
                'success' => true,
                'code' => 'CHECK_PERSON_BY_NNI_SUCCESS',
                'message' => 'Personne trouvée avec le NNI ' . $validated['nni'] . '.',
                'source' => 'oneci',
                'data' => $data,
            ], 200);
        } catch (\Throwable $th) {
            Log::error('Erreur lors de la vérification du NNI: ' . $th->getMessage());

            return response()->json([
                'success' => false,
                'code' => 'CHECK_PERSON_BY_NNI_ERROR',
                'message' => 'Impossible de vérifier le NNI.',
            ], 500);
        }
    }

    private function archivePerson(string $nni, array $data): void
    {
        $attributes = [
            'uin' => (string) ($data['UIN'] ?? $nni),
        ];

        foreach (self::RNPP_ARCHIVE_FIELDS as $apiField => $archiveField) {
            if (!array_key_exists($apiField, $data)) {
                continue;
            }

            $value = $data[$apiField];
            if ($value === '' && in_array($archiveField, [
                'birth_date',
                'mother_birth_date',
                'id_card_expiry_date',
                'id_card_issue_date',
            ], true)) {
                $value = null;
            }

            if ($archiveField === 'size') {
                $value = is_numeric($value) ? (int) $value : null;
            }

            if ($value !== null && !is_scalar($value)) {
                continue;
            }

            $attributes[$archiveField] = $value;
        }

        ArchiveOneci::firstOrCreate(['uin' => $attributes['uin']], $attributes);
    }

    private function formatArchivedPerson(ArchiveOneci $archive): array
    {
        $data = ['UIN' => $archive->getRawOriginal('uin')];

        foreach (self::RNPP_ARCHIVE_FIELDS as $apiField => $archiveField) {
            $data[$apiField] = $archive->getRawOriginal($archiveField);
        }

        return $data;
    }

    public function getPersonByIdClient(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id_client' => ['required', 'string'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'code'    => 'CHECK_ADHERENT_BY_IDCLIENT_INCONNU',
                'message' => 'Le parametre id_client est obligatoire',
            ], 400);
        }

        $validated = $validator->validated();

        try {

            $clienTrouver = Acteur::with('RelationContrat')->where('idClient', $validated['id_client'])->first();

            if(!$clienTrouver){
                return response()->json([
                    'success' => false,
                    'code' => 'CHECK_ADHERENT_BY_IDCLIENT_ERROR',
                    'message' => 'L\'adherent avec ID ' . $validated['id_client'] . ' n\'existe pas.',
                ], 404);
            }

            return response()->json([
                'success' => true,
                'code' => 'CHECK_ADHERENT_BY_IDCLIENT_SUCCESS',
                'message' => 'Le client avec l\'id ' . $validated['id_client'] . ' est trouvée.',
                'data' => $clienTrouver,
            ]);
        } catch (\Throwable $th) {

            Log::error("Error de recuperation du client: " . $th->getMessage());

            return response()->json([
                'success' => false,
                'code' => 'CHECK_ADHERENT_BY_IDCLIENT_ERROR',
                'message' => 'Erreur de recuperation du client.',
            ], 500);
        }
    }

 
}