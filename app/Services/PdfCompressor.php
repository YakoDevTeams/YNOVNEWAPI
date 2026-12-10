<?php

namespace App\Services;

use setasign\Fpdi\Fpdi;
use setasign\Fpdi\PdfParser\PdfParserException;
use Illuminate\Support\Facades\Log;

/**
 * Service de compression de fichiers PDF
 *
 * Utilise FPDI pour régénérer les PDF avec une compression optimisée.
 * Réduit la taille des PDF volumineux (images, métadonnées inutiles).
 */
class PdfCompressor
{
    /**
     * Compresse un fichier PDF
     *
     * @param string $inputPath Chemin du fichier PDF source
     * @param string $outputPath Chemin du fichier PDF compressé
     * @param int $maxSizeKo Taille maximale en Ko (si le fichier est en dessous, pas de compression)
     * @return array ['success' => bool, 'original_size' => int, 'compressed_size' => int, 'ratio' => float]
     */
    public function compress(string $inputPath, string $outputPath, int $maxSizeKo = 1024): array
    {
        if (!file_exists($inputPath)) {
            return [
                'success' => false,
                'error' => 'Fichier source introuvable',
            ];
        }

        $originalSize = filesize($inputPath);
        $originalSizeKo = $originalSize / 1024;

        // Si le fichier est déjà sous le seuil, on ne compresse pas
        if ($originalSizeKo < $maxSizeKo) {
            return [
                'success' => true,
                'compressed' => false,
                'original_size' => $originalSize,
                'compressed_size' => $originalSize,
                'ratio' => 1.0,
                'reason' => 'Fichier déjà sous le seuil de compression',
            ];
        }

        try {
            $pdf = new Fpdi();

            // Nombre de pages
            $pageCount = $pdf->setSourceFile($inputPath);

            if ($pageCount === 0) {
                return [
                    'success' => false,
                    'error' => 'PDF vide ou corrompu',
                ];
            }

            // Importer et régénérer chaque page
            for ($i = 1; $i <= $pageCount; $i++) {
                $templateId = $pdf->importPage($i);
                $size = $pdf->getTemplateSize($templateId);

                $pdf->AddPage(
                    $size['orientation'] ?? 'P',
                    [$size['width'], $size['height']]
                );

                $pdf->useTemplate($templateId);
            }

            // Sauvegarder avec compression
            $pdf->Output($outputPath, 'F');

            $compressedSize = filesize($outputPath);
            $ratio = $compressedSize / $originalSize;

            // Si la compression n'a pas réduit la taille (ratio >= 0.95), on garde l'original
            if ($ratio >= 0.95) {
                @unlink($outputPath);
                copy($inputPath, $outputPath);

                return [
                    'success' => true,
                    'compressed' => false,
                    'original_size' => $originalSize,
                    'compressed_size' => $originalSize,
                    'ratio' => 1.0,
                    'reason' => 'Compression non efficace (ratio >= 95%)',
                ];
            }

            return [
                'success' => true,
                'compressed' => true,
                'original_size' => $originalSize,
                'compressed_size' => $compressedSize,
                'ratio' => $ratio,
                'gain' => $originalSize - $compressedSize,
                'gain_percent' => round((1 - $ratio) * 100, 2),
            ];

        } catch (PdfParserException $e) {
            Log::error('PDF compression error (parser)', [
                'error' => $e->getMessage(),
                'file' => $inputPath,
            ]);

            // En cas d'erreur, on copie l'original
            copy($inputPath, $outputPath);

            return [
                'success' => false,
                'error' => 'Erreur de parsing PDF: ' . $e->getMessage(),
                'original_size' => $originalSize,
                'compressed_size' => $originalSize,
                'ratio' => 1.0,
            ];
        } catch (\Throwable $e) {
            Log::error('PDF compression error (general)', [
                'error' => $e->getMessage(),
                'file' => $inputPath,
            ]);

            // En cas d'erreur, on copie l'original
            copy($inputPath, $outputPath);

            return [
                'success' => false,
                'error' => 'Erreur de compression: ' . $e->getMessage(),
                'original_size' => $originalSize,
                'compressed_size' => $originalSize,
                'ratio' => 1.0,
            ];
        }
    }
}
