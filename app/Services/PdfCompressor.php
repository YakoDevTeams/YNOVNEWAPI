<?php

namespace App\Services;

use setasign\Fpdi\Fpdi;
use setasign\Fpdi\PdfParser\PdfParserException;
use TCPDF;
use Illuminate\Support\Facades\Log;

/**
 * Service de compression de fichiers PDF
 *
 * Utilise FPDI pour régénérer les PDF avec une compression optimisée.
 * Réduit la taille des PDF volumineux (images, métadonnées inutiles).
 * Utilise TCPDF comme fallback pour les PDF complexes que FPDI ne supporte pas.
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
            // Tenter avec FPDI d'abord
            $result = $this->compressWithFpdi($inputPath, $outputPath);

            if ($result['success'] && $result['compressed']) {
                return $result;
            }

            // Si FPDI a échoué ou n'a pas réduit la taille, essayer TCPDF
            if (!$result['success']) {
                Log::info('FPDI compression failed, trying TCPDF fallback', [
                    'file' => $inputPath,
                    'error' => $result['error'] ?? 'Unknown',
                ]);
            }

            $tcpdfResult = $this->compressWithTcpdf($inputPath, $outputPath);

            if ($tcpdfResult['success'] && $tcpdfResult['compressed']) {
                return $tcpdfResult;
            }

            // Si les deux ont échoué, on garde l'original
            @unlink($outputPath);
            copy($inputPath, $outputPath);

            return [
                'success' => true,
                'compressed' => false,
                'original_size' => $originalSize,
                'compressed_size' => $originalSize,
                'ratio' => 1.0,
                'reason' => 'Compression non disponible pour ce PDF (FPDI et TCPDF échoués)',
            ];

        } catch (\Throwable $e) {
            Log::warning('PDF compression error', [
                'error' => $e->getMessage(),
                'file' => $inputPath,
            ]);

            // En cas d'erreur, on copie l'original
            @unlink($outputPath);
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

    /**
     * Compression avec FPDI
     */
    private function compressWithFpdi(string $inputPath, string $outputPath): array
    {
        try {
            $pdf = new Fpdi();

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

            $originalSize = filesize($inputPath);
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
            return [
                'success' => false,
                'error' => 'Erreur de parsing PDF: ' . $e->getMessage(),
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'error' => 'Erreur FPDI: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Compression avec TCPDF
     */
    private function compressWithTcpdf(string $inputPath, string $outputPath): array
    {
        try {
            $originalSize = filesize($inputPath);
            $originalSizeKo = $originalSize / 1024;

            // TCPDF ne supporte pas la compression des PDF existants directement
            // On doit utiliser setasign/fpdi avec TCPDF comme driver
            // Mais TCPDF est déjà utilisé par barryvdh/laravel-dompdf
            
            // Alternative : utiliser exec avec ghostscript si disponible
            if (function_exists('exec') && $this->isGhostscriptAvailable()) {
                return $this->compressWithGhostscript($inputPath, $outputPath);
            }

            // Si ghostscript n'est pas disponible, on échoue
            return [
                'success' => false,
                'error' => 'TCPDF/Ghostscript non disponible',
            ];

        } catch (\Throwable $e) {
            return [
                'success' => false,
                'error' => 'Erreur TCPDF: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Vérifie si Ghostscript est disponible
     */
    private function isGhostscriptAvailable(): bool
    {
        $output = [];
        $returnVar = 0;
        exec('gs --version 2>&1', $output, $returnVar);
        return $returnVar === 0;
    }

    /**
     * Compression avec Ghostscript (plus efficace)
     */
    private function compressWithGhostscript(string $inputPath, string $outputPath): array
    {
        try {
            $originalSize = filesize($inputPath);

            // Commande Ghostscript pour compresser
            // -sDEVICE=pdfwrite : Sortie PDF
            // -dCompatibilityLevel=1.4 : Compatibilité
            // -dPDFSETTINGS=/ebook : Compression moyenne (bon compromis qualité/taille)
            // -dNOPAUSE -dQUIET -dBATCH : Options silencieuses
            $command = sprintf(
                'gs -sDEVICE=pdfwrite -dCompatibilityLevel=1.4 -dPDFSETTINGS=/ebook -dNOPAUSE -dQUIET -dBATCH -sOutputFile=%s %s 2>&1',
                escapeshellarg($outputPath),
                escapeshellarg($inputPath)
            );

            $output = [];
            $returnVar = 0;
            exec($command, $output, $returnVar);

            if ($returnVar !== 0 || !file_exists($outputPath)) {
                return [
                    'success' => false,
                    'error' => 'Erreur Ghostscript: ' . implode(' ', $output),
                ];
            }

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

        } catch (\Throwable $e) {
            return [
                'success' => false,
                'error' => 'Erreur Ghostscript: ' . $e->getMessage(),
            ];
        }
    }
}
