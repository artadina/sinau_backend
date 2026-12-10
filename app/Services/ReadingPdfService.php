<?php

namespace App\Services;

use App\Exceptions\ReadingPdfException;
use App\Models\Module;
use App\Models\Unit;
use Barryvdh\DomPDF\Facade\Pdf;
use Dompdf\Exception as DompdfException;
use Error;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

class ReadingPdfService
{
    public function __construct(private readonly MaterialHtmlSanitizer $sanitizer) {}

    // FR-L39, AC-68, AC-69: render one or many sanitized unit readings without remote resources.
    public function render(Module $module, Collection $units, bool $combined): string
    {
        $previousLimit = (int) ini_get('max_execution_time');
        $renderCompleted = false;
        $this->registerTimeoutResponse($renderCompleted);

        try {
            $this->startExecutionLimit();
            $contents = [];
            $totalCharacters = 0;
            $embeddedImageBytes = 0;
            $maxUnits = (int) config('reading_downloads.max_active_units_per_module');

            if ($combined && $units->count() > $maxUnits) {
                throw $this->tooLarge();
            }
            if ($units->isEmpty()) {
                throw new ReadingPdfException(
                    422,
                    'reading_unavailable',
                    'Belum ada bacaan unit yang tersedia untuk diunduh.',
                );
            }

            foreach ($units as $unit) {
                if (! $unit instanceof Unit || (int) $unit->module_id !== (int) $module->id) {
                    throw new \LogicException('The PDF unit collection must belong to the requested module.');
                }

                $html = $this->sanitizer->sanitize($unit->reading_content, $unit);
                $contents[$unit->id] = $this->embedPrivateImages($html, $unit, $embeddedImageBytes);
                $totalCharacters += mb_strlen($contents[$unit->id]);
                if ($totalCharacters > (int) config('reading_downloads.max_document_characters')) {
                    throw $this->tooLarge();
                }
            }

            $pdf = Pdf::loadView('reading-pdfs.document', [
                'module' => $module,
                'units' => $units->values(),
                'unitContents' => $contents,
                'combined' => $combined,
                'downloadedAt' => now(),
            ])->setPaper('a4', 'portrait')
                ->setOption([
                    'isRemoteEnabled' => false,
                    'isPhpEnabled' => false,
                    'isJavascriptEnabled' => false,
                ]);
            $pdf->render();
            $dompdf = $pdf->getDomPDF();
            $font = $dompdf->getFontMetrics()->getFont('DejaVu Sans', 'normal');
            $dompdf->getCanvas()->page_text(
                490,
                820,
                'Halaman {PAGE_NUM} dari {PAGE_COUNT}',
                $font,
                8,
                [0.25, 0.31, 0.28],
            );

            return $pdf->output();
        } catch (DompdfException $exception) {
            throw new ReadingPdfException(
                503,
                'pdf_generation_failed',
                'PDF bacaan gagal dibuat. Silakan coba lagi.',
                $exception,
            );
        } catch (Error $error) {
            if (str_contains(strtolower($error->getMessage()), 'maximum execution time')) {
                throw new ReadingPdfException(
                    503,
                    'pdf_generation_timeout',
                    'Pembuatan PDF terlalu lama. Kurangi ukuran materi atau coba lagi.',
                    $error,
                );
            }

            throw $error;
        } finally {
            set_time_limit($previousLimit);
            $renderCompleted = true;
        }
    }

    // FR-L39, AC-69: replace execution-limit fatals with an explicit JSON response.
    private function registerTimeoutResponse(bool &$renderCompleted): void
    {
        register_shutdown_function(static function () use (&$renderCompleted): void {
            $error = error_get_last();
            if ($renderCompleted
                || $error === null
                || $error['type'] !== E_ERROR
                || ! str_contains(strtolower($error['message']), 'maximum execution time')) {
                return;
            }

            while (ob_get_level() > 0) {
                ob_end_clean();
            }

            if (! headers_sent()) {
                http_response_code(503);
                header('Content-Type: application/json; charset=utf-8');
                header('Cache-Control: no-store');
            }

            echo json_encode([
                'message' => 'Pembuatan PDF terlalu lama. Kurangi ukuran materi atau coba lagi.',
                'code' => 'pdf_generation_timeout',
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        });
    }

    // FR-L39, AC-69: enforce the centrally configured render time bound.
    private function startExecutionLimit(): void
    {
        $seconds = (int) config('reading_downloads.max_execution_seconds');

        if ($seconds < 1 || ! set_time_limit($seconds)) {
            throw new ReadingPdfException(
                503,
                'pdf_generation_unavailable',
                'Unduhan PDF sedang tidak tersedia. Silakan coba lagi.',
            );
        }
    }

    // FR-L39, AC-69: embed only locally stored sanitized assets and bound their total size.
    private function embedPrivateImages(string $html, Unit $unit, int &$embeddedImageBytes): string
    {
        $pattern = '/<img\b[^>]*\bsrc="\/admin\/units\/'.preg_quote((string) $unit->id, '/')
            .'\/material\/images\/([a-f0-9-]+\.(?:jpg|jpeg|png))"[^>]*>/i';

        return preg_replace_callback($pattern, function (array $matches) use ($unit, &$embeddedImageBytes): string {
            $path = "unit-materials/{$unit->id}/{$matches[1]}";
            $disk = Storage::disk('local');
            if (! $disk->exists($path)) {
                return '';
            }

            $imageBytes = $disk->get($path);
            $embeddedImageBytes += strlen($imageBytes);
            if ($embeddedImageBytes > (int) config('reading_downloads.max_embedded_image_bytes')) {
                throw $this->tooLarge();
            }

            $mime = match (strtolower(pathinfo($matches[1], PATHINFO_EXTENSION))) {
                'jpg', 'jpeg' => 'image/jpeg',
                default => 'image/png',
            };

            return preg_replace(
                '/src="[^"]+"/',
                'src="data:'.$mime.';base64,'.base64_encode($imageBytes).'"',
                $matches[0],
                1,
            ) ?? '';
        }, $html) ?? '';
    }

    // FR-L39, AC-69: use one explicit response for all document-size limits.
    private function tooLarge(): ReadingPdfException
    {
        return new ReadingPdfException(
            413,
            'pdf_too_large',
            'Materi terlalu besar untuk dibuat menjadi PDF. Kurangi ukuran bacaan atau jumlah unit.',
        );
    }
}
