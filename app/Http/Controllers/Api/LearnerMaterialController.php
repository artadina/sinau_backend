<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\UpdateUnitProgressRequest;
use App\Http\Resources\Api\LearnerHomeResource;
use App\Http\Resources\Api\LearnerModuleDetailResource;
use App\Http\Resources\Api\LearnerModuleSummaryResource;
use App\Http\Resources\Api\LearnerUnitCompletionResource;
use App\Http\Resources\Api\LearnerUnitProgressResource;
use App\Http\Resources\Api\LearnerUnitResource;
use App\Models\Module;
use App\Models\Unit;
use App\Models\UnitQuizAttempt;
use App\Services\LearnerModulePopularityService;
use App\Services\LearnerModuleProgressService;
use App\Services\MaterialHtmlSanitizer;
use App\Services\VideoUrlParser;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class LearnerMaterialController extends Controller
{
    // FR-L08, FR-L37, FR-L41, FR-L42, AB-08, AC-14, AC-65, AC-75, AC-76: include creator and popularity while preserving learner-progress ordering.
    public function index(
        Request $request,
        LearnerModuleProgressService $moduleProgress,
        LearnerModulePopularityService $popularity,
    ): AnonymousResourceCollection {
        return $this->moduleList($request, $moduleProgress, $popularity);
    }

    // FR-L41, AB-19, AC-75: provide active modules in a separate all-time popularity order.
    public function trending(
        Request $request,
        LearnerModuleProgressService $moduleProgress,
        LearnerModulePopularityService $popularity,
    ): AnonymousResourceCollection {
        return $this->moduleList($request, $moduleProgress, $popularity, true);
    }

    // FR-L08, FR-L37, FR-L41, FR-L42, AC-14, AC-65, AC-75, AC-76: share creator and summary data across both list orders.
    private function moduleList(
        Request $request,
        LearnerModuleProgressService $moduleProgress,
        LearnerModulePopularityService $popularity,
        bool $sortByPopularity = false,
    ): AnonymousResourceCollection {
        $modules = $this->availableModules();
        $progressByModule = $moduleProgress->summaries($modules, (int) $request->user()->id);
        $learnerCounts = $popularity->learnerCounts($modules->modelKeys());
        $popularityRanks = $popularity->ranks($learnerCounts);

        $modules = $sortByPopularity
            ? $popularity->sortModulesByPopularity($modules, $learnerCounts)
            : $moduleProgress->sortModulesByLearnerStatus($modules, $progressByModule);
        $modules->each(function (Module $module) use ($progressByModule, $learnerCounts, $popularityRanks): void {
            $moduleId = (int) $module->id;
            $summary = $progressByModule[$moduleId];
            $summary['learner_count'] = $learnerCounts[$moduleId];
            $summary['popularity_rank'] = $popularityRanks[$moduleId];
            $module->setAttribute('learner_status', $summary['status']);
            $module->setAttribute('progress_percentage', $summary['progress_percentage']);
            $module->setAttribute('progress_summary', $summary);
        });

        return LearnerModuleSummaryResource::collection($modules);
    }

    // FR-L08, FR-L41, FR-L42, AB-08, AC-14, AC-75, AC-76: load module creators and active-unit metadata.
    private function availableModules(): Collection
    {
        return Module::query()
            ->published()
            ->with('creator:id,name,deleted_at')
            ->withCount([
                'units as active_unit_count' => fn ($query) => $query->where('is_active', true),
            ])
            ->withSum([
                'units as estimated_duration' => fn ($query) => $query
                    ->where('is_active', true)
                    ->whereNotNull('duration'),
            ], 'duration')
            ->get();
    }

    // FR-L09, FR-L37, FR-L39, FR-L40, FR-L42, AB-03, AC-14, AC-65, AC-68, AC-74, AC-76: aggregate module access and progress.
    public function showModule(
        Request $request,
        Module $module,
        LearnerModuleProgressService $moduleProgress,
        LearnerModulePopularityService $popularity,
    ): LearnerModuleDetailResource {
        abort_unless(Module::published()->whereKey($module->id)->exists(), 404);

        $module->load([
            'units' => fn ($query) => $query->where('is_active', true)->orderBy('sequence_order'),
            'creator:id,name,deleted_at',
        ]);
        $summary = $moduleProgress->summaries(
            new Collection([$module]),
            (int) $request->user()->id,
        )[$module->id];
        $summary['learner_count'] = $popularity->learnerCounts([(int) $module->id])[(int) $module->id];
        $unitSteps = collect($summary['steps'])->where('type', 'unit')->keyBy('unit_id');
        $canDownload = ! $summary['locked']
            && $summary['pre_test_status'] === 'selesai'
            && $module->units->isNotEmpty();
        $module->units->each(function (Unit $unit) use ($unitSteps, $canDownload): void {
            $unit->setAttribute('learner_status', $unitSteps->get($unit->id)['status']);
            $unit->setAttribute('can_download', $canDownload);
        });

        $module->setAttribute('progress_percentage', $summary['progress_percentage']);
        $module->setAttribute('progress_summary', $summary);
        $module->setAttribute('pre_test_status', $summary['pre_test_status']);
        $module->setAttribute('post_test_status', $summary['post_test_status']);
        $module->setAttribute('can_download_all', $canDownload);
        $latestReadingUpdate = $module->units()->max('reading_content_updated_at');
        $module->setAttribute(
            'content_updated_at',
            $latestReadingUpdate === null ? null : Carbon::parse($latestReadingUpdate),
        );

        return new LearnerModuleDetailResource($module);
    }

    // FR-L10–FR-L12, FR-S07, AC-15, AC-18, AC-19: protect unit access and return sanitized media.
    public function showUnit(
        Request $request,
        Unit $unit,
        MaterialHtmlSanitizer $sanitizer,
        VideoUrlParser $videoUrlParser,
    ): LearnerUnitResource {
        $this->ensureUnitAccessible($unit, (int) $request->user()->id);

        $progress = DB::table('learner_unit_progress')
            ->where('user_id', $request->user()->id)
            ->where('unit_id', $unit->id)
            ->first();

        $video = $this->videoPayload($unit, $videoUrlParser);
        $readingContent = $sanitizer->sanitize($unit->reading_content, $unit);
        $unit->setAttribute(
            'sanitized_reading_content',
            str_replace(
                '/admin/units/'.$unit->id.'/material/images/',
                '/api/units/'.$unit->id.'/material/images/',
                $readingContent,
            ),
        );
        $unit->setAttribute('video_payload', $video);
        $unit->setAttribute('last_video_pos', $progress === null ? null : (int) $progress->last_video_pos);
        $unit->setAttribute('is_completed', (bool) ($progress?->is_completed ?? false));

        return new LearnerUnitResource($unit);
    }

    // FR-S03, AC-15: upsert the caller's position without changing completion state.
    public function updateProgress(UpdateUnitProgressRequest $request, Unit $unit): JsonResponse
    {
        $userId = (int) $request->user()->id;
        $this->ensureUnitAccessible($unit, $userId);
        $position = (int) $request->validated('last_video_pos');
        $timestamp = now();

        DB::table('learner_unit_progress')->upsert(
            [[
                'user_id' => $userId,
                'unit_id' => $unit->id,
                'last_video_pos' => $position,
                'is_completed' => false,
                'updated_at' => $timestamp,
            ]],
            ['user_id', 'unit_id'],
            ['last_video_pos', 'updated_at'],
        );

        $progress = DB::table('learner_unit_progress')
            ->where('user_id', $userId)
            ->where('unit_id', $unit->id)
            ->first();

        return response()->json([
            'message' => 'Posisi belajar berhasil disimpan.',
            'data' => new LearnerUnitProgressResource([
                'unit_id' => $unit->id,
                'last_video_pos' => $progress->last_video_pos,
                'is_completed' => $progress->is_completed,
            ]),
        ]);
    }

    // FR-L13, FR-L37, AC-17, AC-65: complete once, recalculate module progress, and return the next active unit.
    public function complete(
        Request $request,
        Unit $unit,
        LearnerModuleProgressService $moduleProgress,
    ): JsonResponse {
        $userId = (int) $request->user()->id;
        $this->ensureUnitAccessible($unit, $userId);

        $latestQuizAttempt = UnitQuizAttempt::query()
            ->where('user_id', $userId)
            ->where('unit_id', $unit->id)
            ->orderByDesc('completed_at')
            ->orderByDesc('id')
            ->first();
        $passingGrade = (float) config('content.passing_grade');
        if ($latestQuizAttempt === null || (float) $latestQuizAttempt->score < $passingGrade) {
            $this->abortWithCode(
                403,
                'unit_quiz_not_passed',
                'Selesaikan kuis unit dengan nilai minimal 50 sebelum melanjutkan unit berikutnya.',
            );
        }

        DB::transaction(function () use ($unit, $userId): void {
            $progress = DB::table('learner_unit_progress')
                ->where('user_id', $userId)
                ->where('unit_id', $unit->id)
                ->lockForUpdate()
                ->first();

            if ($progress === null) {
                DB::table('learner_unit_progress')->insert([
                    'user_id' => $userId,
                    'unit_id' => $unit->id,
                    'last_video_pos' => 0,
                    'is_completed' => true,
                    'updated_at' => now(),
                ]);
            } elseif (! $progress->is_completed) {
                DB::table('learner_unit_progress')
                    ->where('user_id', $userId)
                    ->where('unit_id', $unit->id)
                    ->update(['is_completed' => true, 'updated_at' => now()]);
            }
        });

        $module = Module::query()->whereKey($unit->module_id)->get();
        $progressPercentage = $moduleProgress->summaries($module, $userId)[$unit->module_id]['progress_percentage'];
        $nextUnit = Unit::query()
            ->where('module_id', $unit->module_id)
            ->where('is_active', true)
            ->where('sequence_order', '>', $unit->sequence_order)
            ->orderBy('sequence_order')
            ->first(['id', 'title']);

        return response()->json([
            'message' => 'Unit berhasil ditandai selesai.',
            'data' => new LearnerUnitCompletionResource([
                'unit_id' => $unit->id,
                'is_completed' => true,
                'module_progress_percentage' => $progressPercentage,
                'next_unit' => $nextUnit === null
                    ? null
                    : ['id' => $nextUnit->id, 'title' => $nextUnit->title],
            ]),
        ]);
    }

    // FR-L14, AC-17: select the most recently updated accessible progress for this Learner.
    public function home(Request $request): LearnerHomeResource
    {
        $progress = DB::table('learner_unit_progress as progress')
            ->join('units', 'units.id', '=', 'progress.unit_id')
            ->join('modules', 'modules.id', '=', 'units.module_id')
            ->where('progress.user_id', $request->user()->id)
            ->where('units.is_active', true)
            ->where('modules.status', 'published')
            ->whereDate('modules.active_from', '<=', today())
            ->whereDate('modules.active_until', '>=', today())
            ->orderByDesc('progress.updated_at')
            ->orderByDesc('progress.id')
            ->first([
                'units.id as unit_id',
                'units.title as unit_title',
                'units.duration',
                'progress.last_video_pos',
                'modules.id as module_id',
                'modules.title as module_title',
            ]);

        $continueLearning = $progress === null
            ? null
            : [
                'unit_id' => (int) $progress->unit_id,
                'unit_title' => $progress->unit_title,
                'module_id' => (int) $progress->module_id,
                'module_title' => $progress->module_title,
                'remaining_duration' => $progress->duration === null
                    ? null
                    : max(0, (int) $progress->duration - (int) $progress->last_video_pos),
            ];

        return new LearnerHomeResource($continueLearning);
    }

    private function ensureUnitAccessible(Unit $unit, int $userId): void
    {
        if (! Module::published()->whereKey($unit->module_id)->exists()) {
            $this->abortWithCode(403, 'module_unavailable', 'Materi ini belum dapat diakses saat ini.');
        }

        if (! $unit->is_active) {
            $this->abortWithCode(403, 'unit_inactive', 'Unit ini sedang tidak tersedia.');
        }

        $preTestCompleted = DB::table('test_attempts')
            ->where('user_id', $userId)
            ->where('module_id', $unit->module_id)
            ->where('type', 'pre')
            ->whereNotNull('completed_at')
            ->exists();

        if (! $preTestCompleted) {
            $this->abortWithCode(
                403,
                'pretest_required',
                'Selesaikan pre-test modul terlebih dahulu untuk membuka materi.',
            );
        }

        $previousUnit = Unit::query()
            ->where('module_id', $unit->module_id)
            ->where('is_active', true)
            ->where('sequence_order', '<', $unit->sequence_order)
            ->orderByDesc('sequence_order')
            ->first();
        if ($previousUnit !== null) {
            $previousCompleted = DB::table('learner_unit_progress')
                ->where('user_id', $userId)
                ->where('unit_id', $previousUnit->id)
                ->where('is_completed', true)
                ->exists();
            $previousPassed = UnitQuizAttempt::query()
                ->where('user_id', $userId)
                ->where('unit_id', $previousUnit->id)
                ->orderByDesc('completed_at')
                ->orderByDesc('id')
                ->first();
            $previousPassedGrade = $previousPassed !== null
                && (float) $previousPassed->score >= (float) config('content.passing_grade');

            if (! $previousCompleted || ! $previousPassedGrade) {
                $this->abortWithCode(
                    403,
                    'previous_unit_quiz_not_passed',
                    'Selesaikan kuis unit sebelumnya dengan nilai minimal 50 sebelum membuka unit ini.',
                );
            }
        }
    }

    private function videoPayload(Unit $unit, VideoUrlParser $videoUrlParser): array
    {
        $embedUrl = $videoUrlParser->youtubeEmbedUrl($unit->video_url);
        if ($embedUrl !== null) {
            return ['type' => 'youtube', 'video_id' => basename((string) parse_url($embedUrl, PHP_URL_PATH))];
        }

        $parts = parse_url($unit->video_url);
        if ($videoUrlParser->isYoutubeHost($unit->video_url)
            || ! filter_var($unit->video_url, FILTER_VALIDATE_URL)
            || ! in_array($parts['scheme'] ?? '', ['http', 'https'], true)
            || empty($parts['host'])
            || isset($parts['user'])
            || isset($parts['pass'])) {
            $this->abortWithCode(422, 'video_unavailable', 'Video unit belum dapat diputar.');
        }

        return ['type' => 'file', 'url' => $unit->video_url];
    }

    private function abortWithCode(int $status, string $code, string $message): never
    {
        throw new HttpResponseException(response()->json([
            'message' => $message,
            'code' => $code,
        ], $status));
    }
}
