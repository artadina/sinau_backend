<?php

namespace App\Http\Controllers\Web\Superadmin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Superadmin\ApproveModuleRequest;
use App\Http\Requests\Superadmin\DecideModuleExtensionRequest;
use App\Http\Requests\Superadmin\RequestModuleRevisionRequest;
use App\Http\Requests\Superadmin\TakedownModuleRequest;
use App\Models\Module;
use App\Models\ModuleExtensionRequest;
use App\Services\MaterialHtmlSanitizer;
use App\Services\ModuleGovernanceService;
use App\Services\VideoUrlParser;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ModuleReviewController extends Controller
{
    // PS-20, PS-27: prioritize publication urgency while keeping SLA review tracking independent.
    public function index(Request $request, ModuleGovernanceService $governance): View
    {
        $today = $governance->todayInJakarta();
        $todayDate = $today->toDateString();
        $activeTab = in_array($request->query('tab'), ['review', 'extensions'], true)
            ? $request->query('tab')
            : 'review';
        $filter = in_array($request->query('filter'), ['all', 'late', 'today'], true)
            ? $request->query('filter')
            : 'all';
        $submissionQuery = Module::query()
            ->where('status', 'submitted')
            ->with(['creator', 'revisionOf']);

        if ($activeTab === 'review' && $filter === 'late') {
            $submissionQuery->whereDate('active_from', '<', $todayDate);
        } elseif ($activeTab === 'review' && $filter === 'today') {
            $submissionQuery->whereDate('active_from', $todayDate);
        }

        $submissions = $submissionQuery
            ->orderByRaw('CASE WHEN active_from < ? THEN 0 WHEN active_from = ? THEN 1 ELSE 2 END', [$todayDate, $todayDate])
            ->orderByRaw('CASE WHEN active_from < ? THEN active_from END ASC', [$todayDate])
            ->orderBy('active_from')
            ->orderBy('submitted_at')
            ->orderBy('id')
            ->paginate(10, ['*'], 'submissions')
            ->withQueryString();
        $submissions->getCollection()->each(function (Module $module) use ($governance, $today): void {
            $daysUntilStart = $module->active_from === null ? null : (int) $today->diffInDays(
                CarbonImmutable::parse($module->active_from->toDateString(), 'Asia/Jakarta'),
                false,
            );
            $module->setAttribute('publication_urgency_label', $module->active_from === null
                ? 'Tanggal tayang belum diatur'
                : match (true) {
                    $daysUntilStart < 0 => 'Terlambat '.abs($daysUntilStart).' hari',
                    $daysUntilStart === 0 => 'Tayang hari ini',
                    $daysUntilStart === 1 => 'Tayang besok',
                    default => 'Tayang dalam '.$daysUntilStart.' hari',
                });
            $module->setAttribute('publication_urgency_class', $daysUntilStart !== null && $daysUntilStart < 0
                ? 'bg-rose-100 text-rose-800'
                : ($daysUntilStart !== null && $daysUntilStart <= 1 ? 'bg-amber-100 text-amber-900' : 'bg-slate-100 text-slate-700'));
            $module->setAttribute(
                'near_sla',
                $module->submitted_at !== null && $governance->isNearSla($module->submitted_at, $today),
            );
            $module->setAttribute(
                'past_sla',
                $module->submitted_at !== null && $governance->isPastSla($module->submitted_at, $today),
            );
        });

        $extensions = ModuleExtensionRequest::query()
            ->join('modules', 'modules.id', '=', 'module_extension_requests.module_id')
            ->where('module_extension_requests.status', 'pending')
            ->select('module_extension_requests.*')
            ->with(['module.creator', 'requester'])
            ->orderBy('modules.active_until')
            ->orderBy('module_extension_requests.created_at')
            ->orderBy('module_extension_requests.id')
            ->paginate(10, ['module_extension_requests.*'], 'extensions')
            ->withQueryString();
        $extensions->getCollection()->each(function ($extension) use ($today): void {
            $expiry = $extension->module?->active_until;
            $days = $expiry === null ? null : (int) $today->diffInDays(
                CarbonImmutable::parse($expiry->toDateString(), 'Asia/Jakarta'),
                false,
            );
            $extension->setAttribute('days_until_expiry', $days);
        });

        return view('superadmin.modules.index', [
            'submissions' => $submissions,
            'activeTab' => $activeTab,
            'filter' => $filter,
            'allModules' => Module::query()
                ->with(['creator'])
                ->withCount('units')
                ->orderByDesc('id')
                ->paginate(10, ['*'], 'modules')
                ->withQueryString(),
            'extensions' => $extensions,
        ]);
    }

    // PS-23–PS-26: reviewer preview is read-only and never loads learner attempts or scores.
    public function show(
        Module $module,
        MaterialHtmlSanitizer $sanitizer,
        VideoUrlParser $videoUrlParser,
    ): View
    {
        $module->load([
            'creator',
            'units.quizzes',
            'testQuestions',
            'reviews.actor',
        ]);
        $module->units->each(fn ($unit) => $unit->setAttribute(
            'preview_reading_content',
            preg_replace_callback(
                '#/admin/units/\d+/material/images/([A-Za-z0-9.-]+)#',
                fn (array $matches): string => route(
                    'superadmin.modules.units.material-images.show',
                    [$module, $unit, $matches[1]],
                    false,
                ),
                $sanitizer->sanitize($unit->reading_content, $unit),
            ),
        ));
        $module->units->each(fn ($unit) => $unit->setAttribute(
            'youtube_embed_url',
            $videoUrlParser->youtubeEmbedUrl($unit->video_url),
        ));
        $today = app(ModuleGovernanceService::class)->todayInJakarta();
        $activeFrom = $module->active_from?->toDateString();
        $lateStart = $activeFrom !== null && $activeFrom < $today->toDateString();
        $approvalBlocked = $activeFrom === null || ($lateStart && (
            $module->active_until === null
            || $module->active_until->toDateString() < $today->addDays(30)->toDateString()
        ));

        return view('superadmin.modules.show', [
            'module' => $module,
            'lateStart' => $lateStart,
            'approvalBlocked' => $approvalBlocked,
            'approvalNeedsAutomaticRevision' => $lateStart && $approvalBlocked,
        ]);
    }

    // PS-20, PS-23–PS-29: shift viable late submissions to today and audit approval atomically.
    public function approve(
        ApproveModuleRequest $request,
        Module $module,
        ModuleGovernanceService $governance,
    ): RedirectResponse {
        $source = null;
        $today = $governance->todayInJakarta();
        $outcome = DB::transaction(function () use ($request, $module, $governance, &$source, $today): array {
            $locked = Module::query()->lockForUpdate()->findOrFail($module->id);
            abort_unless($locked->status === 'submitted', 403);

            $oldStart = $locked->active_from?->toDateString();
            if ($oldStart === null) {
                throw ValidationException::withMessages([
                    'active_from' => 'Tanggal mulai periode aktif belum diisi. Minta revisi agar Admin melengkapinya sebelum persetujuan.',
                ]);
            }
            $isLate = $oldStart !== null && $oldStart < $today->toDateString();
            $hasThirtyDays = $locked->active_until !== null
                && $locked->active_until->toDateString() >= $today->addDays(30)->toDateString();
            if ($isLate && ! $hasThirtyDays) {
                $note = 'Periode aktif perlu diperbarui karena tanggal mulai sudah terlewat.';
                $from = $locked->status;
                $locked->update(['status' => 'revision_required']);
                $governance->record(
                    $locked,
                    'revision_requested',
                    $request->user(),
                    $from,
                    'revision_required',
                    $note,
                    ['automatic' => true, 'reason' => $oldStart === null ? 'missing_active_from' : 'insufficient_active_period'],
                );

                return ['revision_required' => true, 'date_shifted' => false];
            }

            if ($isLate) {
                $locked->update(['active_from' => $today->toDateString()]);
            }
            $from = $locked->status;
            $to = $locked->active_from->toDateString() > $today->toDateString() ? 'approved' : 'published';
            $locked->update([
                'status' => $to,
                'approved_by' => $request->user()->id,
                'approved_at' => now(),
            ]);

            if ($isLate) {
                $governance->record(
                    $locked,
                    'publication_date_adjusted',
                    $request->user(),
                    $from,
                    $from,
                    null,
                    [
                        'old_active_from' => $oldStart,
                        'new_active_from' => $today->toDateString(),
                    ],
                );
            }
            $governance->record(
                $locked,
                'approved',
                $request->user(),
                $from,
                $to,
                null,
                [
                    'policy_checks' => $request->validated('policy_checks'),
                    ...($isLate ? [
                        'old_active_from' => $oldStart,
                        'new_active_from' => $today->toDateString(),
                    ] : []),
                ],
            );

            if ($locked->revision_of_id !== null) {
                $source = Module::query()->lockForUpdate()->findOrFail($locked->revision_of_id);
                if ($source->status === 'published') {
                    $sourceFrom = $source->status;
                    $source->update(['status' => 'archived']);
                    $governance->record(
                        $source,
                        'revision_replaced',
                        $request->user(),
                        $sourceFrom,
                        'archived',
                        'Versi baru disetujui.',
                        ['replacement_module_id' => $locked->id],
                    );
                }
            }

            return [
                'revision_required' => false,
                'date_shifted' => $isLate,
                'old_active_from' => $oldStart,
            ];
        });

        if ($outcome['revision_required']) {
            $governance->notifyAdmin(
                $module,
                'revision_required',
                "Modul '{$module->title}' perlu direvisi: Periode aktif perlu diperbarui karena tanggal mulai sudah terlewat.",
            );

            return redirect()->route('superadmin.modules.show', $module)
                ->with('status', 'Modul dikembalikan ke Admin karena periode aktif perlu diperbarui.');
        }

        $governance->notifyAdmin($module, 'module_approved', "Modul '{$module->title}' disetujui.");
        if ($outcome['date_shifted']) {
            $oldDate = CarbonImmutable::parse($outcome['old_active_from'], 'Asia/Jakarta')
                ->locale('id')->translatedFormat('j M Y');
            $newDate = $today->locale('id')->translatedFormat('j M Y');
            $governance->notifyAdmin(
                $module,
                'publication_date_adjusted',
                "Tanggal tayang modul '{$module->title}' berubah dari {$oldDate} menjadi {$newDate} karena persetujuan dilakukan setelah tanggal mulai.",
            );
        }
        if ($source !== null) {
            $governance->notifyAdmin(
                $source,
                'module_archived',
                "Versi lama modul '{$source->title}' diarsipkan setelah versi baru disetujui.",
            );
        }

        return redirect()->route('superadmin.modules.show', $module)
            ->with('status', $outcome['date_shifted']
                ? 'Modul berhasil disetujui dan tanggal tayangnya diubah menjadi hari ini.'
                : 'Modul berhasil disetujui.');
    }

    // PS-28: send the module back with a mandatory revision note.
    public function requestRevision(
        RequestModuleRevisionRequest $request,
        Module $module,
        ModuleGovernanceService $governance,
    ): RedirectResponse {
        DB::transaction(function () use ($request, $module, $governance): void {
            $locked = Module::query()->lockForUpdate()->findOrFail($module->id);
            abort_unless($locked->status === 'submitted', 403);
            $from = $locked->status;
            $locked->update(['status' => 'revision_required']);
            $governance->record(
                $locked,
                'revision_requested',
                $request->user(),
                $from,
                'revision_required',
                $request->validated('notes'),
            );
        });

        $governance->notifyAdmin(
            $module,
            'revision_required',
            "Modul '{$module->title}' perlu direvisi: ".$request->validated('notes'),
        );

        return redirect()->route('superadmin.modules.show', $module)
            ->with('status', 'Catatan revisi berhasil dikirim kepada Admin pemilik.');
    }

    // PS-23, PS-29: takedown archives immediately and records the required reason.
    public function takedown(
        TakedownModuleRequest $request,
        Module $module,
        ModuleGovernanceService $governance,
    ): RedirectResponse {
        DB::transaction(function () use ($request, $module, $governance): void {
            $locked = Module::query()->lockForUpdate()->findOrFail($module->id);
            abort_unless($locked->status === 'published', 403);
            $from = $locked->status;
            $locked->update(['status' => 'archived']);
            $governance->record(
                $locked,
                'takedown',
                $request->user(),
                $from,
                'archived',
                $request->validated('reason'),
            );
        });

        $governance->notifyAdmin(
            $module,
            'module_takedown',
            "Modul '{$module->title}' diturunkan: ".$request->validated('reason'),
        );

        return redirect()->route('superadmin.modules.show', $module)
            ->with('status', 'Modul berhasil diturunkan dan langsung tidak lagi tersedia.');
    }

    // PS-22, PS-29: extension decisions are bound to a single pending request.
    public function decideExtension(
        DecideModuleExtensionRequest $request,
        ModuleExtensionRequest $extension,
        ModuleGovernanceService $governance,
    ): RedirectResponse {
        $module = $extension->module;
        DB::transaction(function () use ($request, $extension, $governance, $module): void {
            $locked = ModuleExtensionRequest::query()->lockForUpdate()->findOrFail($extension->id);
            abort_unless($locked->status === 'pending', 409);
            $lockedModule = Module::query()->lockForUpdate()->findOrFail($locked->module_id);
            abort_unless($lockedModule->status === 'published', 409);

            $approved = $request->validated('decision') === 'approve';
            if ($approved) {
                abort_unless(
                    $lockedModule->active_from !== null
                        && $locked->requested_active_until->lessThanOrEqualTo(
                            $lockedModule->active_from->copy()->addMonthsNoOverflow(12),
                        ),
                    422,
                );
                $lockedModule->update(['active_until' => $locked->requested_active_until]);
            }

            $locked->update([
                'status' => $approved ? 'approved' : 'rejected',
                'decided_by' => $request->user()->id,
                'decided_at' => now(),
                'decision_notes' => $request->validated('notes'),
            ]);
            $governance->record(
                $lockedModule,
                $approved ? 'extension_approved' : 'extension_rejected',
                $request->user(),
                'published',
                'published',
                $request->validated('notes'),
                [
                    'extension_request_id' => $locked->id,
                    'active_until' => $approved
                        ? $locked->requested_active_until->toDateString()
                        : $locked->previous_active_until->toDateString(),
                ],
            );
        });

        $approved = $request->validated('decision') === 'approve';
        $governance->notifyAdmin(
            $module,
            $approved ? 'extension_approved' : 'extension_rejected',
            $approved
                ? "Perpanjangan modul '{$module->title}' disetujui."
                : "Perpanjangan modul '{$module->title}' ditolak: ".$request->validated('notes'),
        );

        return redirect()->route('superadmin.modules.index')
            ->with('status', $approved ? 'Perpanjangan disetujui.' : 'Perpanjangan ditolak.');
    }
}
