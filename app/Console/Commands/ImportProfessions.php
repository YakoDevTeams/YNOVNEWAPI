<?php

namespace App\Console\Commands;

use App\Models\Api\Ynov\parameter\Profession;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class ImportProfessions extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'profession:import
                            {--chunk=500 : Nombre de lignes à importer par exécution}
                            {--fresh : Réinitialise la progression et relance l\'import depuis le début}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Importe les professions depuis database/data/professions.csv (updateOrCreate sur code_profession)';

    private const CSV_FILE = 'professions.csv';

    // Longueurs maximales des colonnes en base (migration professions).
    private const MAX_CODE = 100;
    private const MAX_LIBELLE = 100;

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        if ($this->option('fresh')) {
            $this->resetProgress();
            $this->info('Progression réinitialisée.');
        }

        $path = database_path('data/' . self::CSV_FILE);
        if (!is_file($path)) {
            $this->error("Fichier introuvable : {$path}");
            $this->line('Convertissez Profession.xlsx en CSV UTF-8 avec l\'en-tête : CodeProfession,MonLibelle');
            return self::FAILURE;
        }

        $chunk = max(1, (int) $this->option('chunk'));

        $doneKey = 'profession_import_done';
        $offsetKey = 'profession_import_offset';
        $totalKey = 'profession_import_total';

        if (cache()->get($doneKey)) {
            $this->info('Import déjà terminé, rien à faire. Utilisez --fresh pour recommencer.');
            return self::SUCCESS;
        }

        $offset = (int) cache()->get($offsetKey, 0);
        $total = (int) cache()->get($totalKey, 0);

        $handle = fopen($path, 'r');
        if (!$handle) {
            $this->error("Impossible d'ouvrir {$path}");
            return self::FAILURE;
        }

        // Header : on le saute (attendu : CodeProfession,MonLibelle)
        $header = fgetcsv($handle);
        if ($header === false) {
            $this->error('Fichier CSV vide.');
            fclose($handle);
            return self::FAILURE;
        }

        // Avance à l'offset (lignes déjà importées)
        for ($i = 0; $i < $offset; $i++) {
            if (fgetcsv($handle) === false) break;
        }

        $created = 0;
        $updated = 0;
        $skipped = 0;
        $line = $offset;
        $processed = 0;

        while (($data = fgetcsv($handle)) !== false) {
            $line++;
            $total++;
            $processed++;

            $row = $this->mapRow($data, $line);
            if (!$row) {
                $skipped++;
            } else {
                // updateOrCreate : le CSV écrase MonLibelle si le code existe.
                $profession = Profession::where('code_profession', $row['code_profession'])->first();
                if ($profession) {
                    if ($profession->MonLibelle !== $row['MonLibelle']) {
                        $profession->update(['MonLibelle' => $row['MonLibelle']]);
                        $updated++;
                    }
                } else {
                    Profession::create($row);
                    $created++;
                }
            }

            if ($processed >= $chunk) {
                break;
            }
        }

        $eof = feof($handle);
        fclose($handle);

        cache()->forever($offsetKey, $line);
        cache()->forever($totalKey, $total);

        $this->info("Import : {$created} créé(s), {$updated} mis à jour, {$skipped} ignoré(s) (ligne {$line}).");

        if ($eof || $processed < $chunk) {
            cache()->forever($doneKey, true);
            $this->info('Import terminé.');
        } else {
            $this->warn("Chunk atteint. Relancez la commande pour continuer (ou utilisez --chunk plus grand).");
        }

        return self::SUCCESS;
    }

    /**
     * Convertit une ligne CSV en données profession, ou null si invalide.
     *
     * @param  array<int, string|null>  $data
     * @return array<string, mixed>|null
     */
    private function mapRow(array $data, int $line): ?array
    {
        // CSV attendu : code_profession, MonLibelle (1re colonne = code)
        [$code, $libelle] = array_pad($data, 2, null);

        $code = $code !== null ? trim((string) $code) : '';
        $libelle = $libelle !== null ? trim((string) $libelle) : '';

        // code_profession est nullable/non unique en base : une clé NULL
        // rendrait updateOrCreate dangereux → on ignore les lignes sans code.
        if ($code === '') {
            $this->warn("Ligne {$line} ignorée : code_profession vide.");
            return null;
        }

        if ($libelle === '') {
            $this->warn("Ligne {$line} ignorée : MonLibelle vide (code : {$code}).");
            return null;
        }

        return [
            'uuid_profession' => (string) Str::uuid(),
            'code_profession' => mb_substr($code, 0, self::MAX_CODE),
            'MonLibelle' => mb_substr($libelle, 0, self::MAX_LIBELLE),
        ];
    }

    private function resetProgress(): void
    {
        cache()->forget('profession_import_done');
        cache()->forget('profession_import_offset');
        cache()->forget('profession_import_total');
    }
}
