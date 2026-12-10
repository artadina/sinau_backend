<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ReadingPdfException;
use App\Http\Controllers\Controller;
use App\Models\Module;
use App\Models\Unit;
use App\Services\ReadingPdfService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class LearnerReadingDownloadController extends Controller
{
    // FR-L39, AC-68: download only sanitized reading for an active unit in an eligible module.
    public function unit(Request $request, Unit $unit, ReadingPdfService $pdf): Response|JsonResponse
    {
        $module = Module::query()->findOrFail($unit->module_id);
        $this->ensureDownloadAccess($module, (int) $request->user()->id);

        if (! $unit->is_active) {
            return $this->denied(
                'unit_inactive',
                'Unduhan hanya tersedia untuk unit yang aktif di modul.',
            );
        }

        $filename = $this->filename($module, 'unit-'.(Str::slug($unit->title) ?: 'unit-'.$unit->id));

        return $this->download($pdf, $module, collect([$unit]), false, $filename);
    }

    // FR-L39, AC-69: combine the module's current active-unit readings in sequence order.
    public function module(Request $request, Module $module, ReadingPdfService $pdf): Response|JsonResponse
    {
        $this->ensureDownloadAccess($module, (int) $request->user()->id);
        $units = $module->units()
            ->where('is_active', true)
            ->orderBy('sequence_order')
            ->get();
        $filename = $this->filename($module, 'semua-unit');

        return $this->download($pdf, $module, $units, true, $filename);
    }

    // FR-L39, AC-68, AC-69: both downloads use the same authorization checks and response format.
    private function ensureDownloadAccess(Module $module, int $userId): void
    {
        if (! Module::published()->whereKey($module->id)->exists()) {
            abort(response()->json([
                'message' => 'Unduhan hanya tersedia untuk modul terbit dalam periode aktif.',
                'code' => 'module_unavailable',
            ], 403));
        }

        $preTestCompleted = DB::table('test_attempts')
            ->where('user_id', $userId)
            ->where('module_id', $module->id)
            ->where('type', 'pre')
            ->whereNotNull('completed_at')
            ->exists();

        if (! $preTestCompleted) {
            abort(response()->json([
                'message' => 'Selesaikan pre-test modul terlebih dahulu untuk mengunduh bacaan.',
                'code' => 'pretest_required',
            ], 403));
        }
    }

    // FR-L39, AC-68, AC-69: translate bounded-render errors into an explicit API response.
    private function download(
        ReadingPdfService $pdf,
        Module $module,
        Collection $units,
        bool $combined,
        string $filename,
    ): Response|JsonResponse {
        try {
            $contents = $pdf->render($module, $units, $combined);
        } catch (ReadingPdfException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
                'code' => $exception->errorCode,
            ], $exception->status);
        }

        return response($contents, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    // FR-L39, AC-69: use sanitized slugs and stable fallbacks for attachment filenames.
    private function filename(Module $module, string $suffix): string
    {
        $moduleSlug = Str::slug($module->title) ?: 'modul-'.$module->id;

        return "sinau-{$moduleSlug}-{$suffix}.pdf";
    }

    // FR-L39, AC-68: return localized authorization errors as structured JSON.
    private function denied(string $code, string $message): JsonResponse
    {
        return response()->json(['message' => $message, 'code' => $code], 403);
    }
}
