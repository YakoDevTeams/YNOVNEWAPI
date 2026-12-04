<?php

namespace Database\Seeders;

use App\Models\Api\Ynov\parameter\DocumentRequis;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DocumentRequisSeeder extends Seeder
{
    /**
     * Seeder des documents requis par module métier :
     * - E-PRESTATION
     * - E-SINISTRE
     * - E-SOUSCRIPTION
     * - E-RDV
     */
    public function run(): void
    {
        $documents = [
            [
                'libelle' => 'Carte nationale d\'identité',
                'description' => 'Copie recto-verso de la pièce d\'identité en cours de validité',
                'module' => ['E-PRESTATION', 'E-SINISTRE', 'E-SOUSCRIPTION', 'E-RDV'],
            ],
            [
                'libelle' => 'Passeport',
                'description' => 'Copie des pages d\'identité du passeport en cours de validité',
                'module' => ['E-PRESTATION', 'E-SINISTRE', 'E-SOUSCRIPTION', 'E-RDV'],
            ],
            [
                'libelle' => 'Justificatif de domicile',
                'description' => 'Facture d\'eau, d\'électricité ou tout document officiel de moins de 3 mois',
                'module' => ['E-PRESTATION', 'E-SINISTRE', 'E-SOUSCRIPTION', 'E-RDV'],
            ],
            [
                'libelle' => 'Relevé d\'identité bancaire',
                'description' => 'RIB du compte bénéficiaire des paiements',
                'module' => ['E-PRESTATION', 'E-SINISTRE', 'E-SOUSCRIPTION', 'E-RDV'],
            ],
            [
                'libelle' => 'Acte de décès',
                'description' => 'Copie intégrale de l\'acte de décès du défunt',
                'module' => ['E-SINISTRE', 'E-PRESTATION'],
            ],
            [
                'libelle' => 'Certificat médical',
                'description' => 'Certificat médical établi par un médecin agréé',
                'module' => ['E-SOUSCRIPTION', 'E-SINISTRE'],
            ],
            [
                'libelle' => 'Bulletin de souscription',
                'description' => 'Bulletin d\'adhésion signé par le souscripteur',
                'module' => ['E-SOUSCRIPTION'],
            ],
            [
                'libelle' => 'Contrat / Police d\'assurance',
                'description' => 'Copie du contrat ou de la police d\'assurance',
                'module' => ['E-PRESTATION', 'E-SINISTRE'],
            ],
            [
                'libelle' => 'Formulaire de demande',
                'description' => 'Formulaire de demande dûment rempli, daté et signé',
                'module' => ['E-PRESTATION', 'E-SINISTRE'],
            ],
            [
                'libelle' => 'Photo d\'identité',
                'description' => 'Photo d\'identité récente au format demandé',
                'module' => ['E-SOUSCRIPTION', 'E-RDV'],
            ],
            [
                'libelle' => 'Acte de naissance',
                'description' => 'Copie intégrale de l\'acte de naissance',
                'module' => ['E-SOUSCRIPTION', 'E-PRESTATION'],
            ],
            [
                'libelle' => 'Justificatif de revenus',
                'description' => 'Derniers bulletins de salaire ou attestation de revenus',
                'module' => ['E-SOUSCRIPTION'],
            ],
        ];

        foreach ($documents as $document) {
            $this->createOrUpdate($document);
        }
    }

    private function createOrUpdate(array $document): void
    {
        $modules = collect($document['module'])
            ->map(fn ($module) => strtoupper(trim($module)))
            ->filter()
            ->unique()
            ->values()
            ->toArray();

        $documentRequis = DocumentRequis::query()->firstOrCreate(
            ['libelle' => $document['libelle']],
            [
                'uuid_document_requis' => (string) Str::uuid(),
                'code' => RefgenerateCode(DocumentRequis::class, 'DOCREQ-', 'code'),
            ]
        );

        $documentRequis->update([
            'description' => $document['description'] ?? null,
            'module' => $modules,
            'status' => 'actif',
        ]);
    }
}
