<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\BulkStoreTestQuestionsRequest;
use App\Http\Requests\Admin\StoreTestQuestionRequest;
use App\Http\Requests\Admin\UpdateQuestionSettingsRequest;
use App\Http\Requests\Admin\UpdateTestQuestionRequest;
use App\Models\Module;
use App\Models\TestQuestion;
use App\Services\QuestionHtmlSanitizer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class TestQuestionController extends Controller
{
    public function __construct(private readonly QuestionHtmlSanitizer $questionHtmlSanitizer) {}

    // FR-A05, AB-12
    public function index(Module $module, string $type): View
    {
        $this->ensureValidType($type);

        $questions = $module->testQuestions()->where('type', $type)->orderBy('id')->get();
        foreach ($questions as $question) {
            $question->setAttribute('question_text_html', $this->questionHtmlSanitizer->sanitize($question->question_text, $module));
            $question->setAttribute('explanation_html', $this->questionHtmlSanitizer->sanitize($question->explanation, $module));
        }

        return view('admin.questions.index', [
            'module' => $module,
            'type' => $type,
            'questions' => $questions,
            'preCount' => $module->testQuestions()->where('type', 'pre')->count(),
            'postCount' => $module->testQuestions()->where('type', 'post')->count(),
            'clearImportedQuestions' => session('question-imported', false),
        ]);
    }

    // FR-A05: render the isolated review page for a locally parsed CSV.
    public function import(Module $module, string $type, Request $request): View
    {
        $this->ensureValidType($type);
        $importMode = in_array($request->query('mode'), ['append', 'replace'], true)
            ? $request->query('mode')
            : 'append';

        return view('admin.questions.import', [
            'module' => $module,
            'type' => $type,
            'importMode' => $importMode,
            'existingCount' => $module->testQuestions()->where('type', $type)->count(),
            'existingQuestionTexts' => $module->testQuestions()->where('type', $type)->pluck('question_text'),
        ]);
    }

    // FR-A05
    public function create(Module $module, string $type): View
    {
        $this->ensureValidType($type);

        return view('admin.questions.form', [
            'module' => $module,
            'type' => $type,
            'question' => new TestQuestion([
                'question_format' => 'multiple_choice',
                'options' => ['A' => '', 'B' => ''],
                'correct_keys' => ['A'],
            ]),
        ]);
    }

    // FR-A05, AC-42
    public function store(StoreTestQuestionRequest $request, Module $module, string $type): RedirectResponse
    {
        $this->ensureValidType($type);
        $data = $request->validated();
        unset($data['type']);
        $data = $this->sanitizeQuestionText($data, $module);
        $data['correct_key'] = $data['correct_keys'][0];
        $module->testQuestions()->create($data + ['type' => $type]);

        return redirect()->route('admin.modules.questions.index', [$module, $type])
            ->with('status', 'Soal berhasil ditambahkan.');
    }

    // FR-A05, AB-12: save a reviewed batch atomically.
    public function storeBulk(
        BulkStoreTestQuestionsRequest $request,
        Module $module,
        string $type,
    ): RedirectResponse {
        $this->ensureValidType($type);
        $validated = $request->validated();
        $questions = $validated['questions'];
        $source = $validated['source'];
        $importMode = $validated['import_mode'];
        if ($source !== 'csv' && $importMode !== 'append') {
            throw ValidationException::withMessages([
                'import_mode' => 'Mode Ganti semua hanya tersedia untuk impor CSV.',
            ]);
        }
        $questions = array_map(
            fn (array $question): array => $this->sanitizeQuestionText($question, $module),
            $questions,
        );

        DB::transaction(function () use ($module, $type, $questions, $importMode): void {
            $lockedModule = Module::query()->lockForUpdate()->findOrFail($module->id);
            abort_unless(in_array($lockedModule->status, ['draft', 'revision_required'], true), 403);
            if ($importMode === 'replace') {
                $lockedModule->testQuestions()->where('type', $type)->delete();
            }

            foreach ($questions as $question) {
                $question['correct_key'] = $question['correct_keys'][0];
                $lockedModule->testQuestions()->create($question + ['type' => $type]);
            }

            if ($importMode === 'replace') {
                $setting = $type === 'pre' ? 'pre_question_count' : 'post_question_count';
                if ($lockedModule->{$setting} !== null && $lockedModule->{$setting} > count($questions)) {
                    $lockedModule->update([$setting => count($questions)]);
                }
            }
        });

        return redirect()->route('admin.modules.questions.index', [$module, $type])
            ->with('status', $importMode === 'replace'
                ? count($questions).' soal berhasil mengganti bank soal.'
                : count($questions).' soal berhasil ditambahkan.')
            ->with('question-imported', $source === 'csv');
    }

    // FR-A05
    public function edit(Module $module, string $type, TestQuestion $question): View
    {
        $this->assertQuestionType($type, $question);

        return view('admin.questions.form', compact('module', 'type', 'question'));
    }

    // FR-A05, AC-42
    public function update(
        UpdateTestQuestionRequest $request,
        Module $module,
        string $type,
        TestQuestion $question,
    ): RedirectResponse {
        $this->assertQuestionType($type, $question);
        $data = $request->validated();
        unset($data['type']);
        $data = $this->sanitizeQuestionText($data, $module);
        $data['correct_key'] = $data['correct_keys'][0];
        $question->update($data);

        return redirect()->route('admin.modules.questions.index', [$module, $type])
            ->with('status', 'Soal berhasil diperbarui.');
    }

    // FR-A05
    public function destroy(Module $module, string $type, TestQuestion $question): RedirectResponse
    {
        $this->assertQuestionType($type, $question);
        DB::transaction(function () use ($module, $type, $question): void {
            $lockedModule = Module::query()->lockForUpdate()->findOrFail($module->id);
            abort_unless(in_array($lockedModule->status, ['draft', 'revision_required'], true), 403);
            $lockedQuestion = $lockedModule->testQuestions()
                ->where('type', $type)
                ->lockForUpdate()
                ->findOrFail($question->id);
            $lockedQuestion->delete();
            $this->reduceConfiguredQuestionCount(
                $lockedModule,
                $type,
                $lockedModule->testQuestions()->where('type', $type)->count(),
            );
        });

        return redirect()->route('admin.modules.questions.index', [$module, $type])
            ->with('status', 'Soal berhasil dihapus.');
    }

    // FR-A05, PS-30: delete a selected bank batch atomically without changing attempt scores.
    public function destroyBulk(Request $request, Module $module, string $type): RedirectResponse
    {
        $this->ensureValidType($type);
        $ids = $request->validate([
            'question_ids' => ['required', 'array', 'list', 'min:1'],
            'question_ids.*' => ['required', 'integer', 'distinct'],
        ])['question_ids'];

        DB::transaction(function () use ($module, $type, $ids): void {
            $lockedModule = Module::query()->lockForUpdate()->findOrFail($module->id);
            abort_unless(in_array($lockedModule->status, ['draft', 'revision_required'], true), 403);
            $questions = $lockedModule->testQuestions()
                ->where('type', $type)
                ->whereIn('id', $ids)
                ->lockForUpdate()
                ->get();
            abort_unless($questions->count() === count($ids), 404);
            $questions->each->delete();
            $this->reduceConfiguredQuestionCount(
                $lockedModule,
                $type,
                $lockedModule->testQuestions()->where('type', $type)->count(),
            );
        });

        return redirect()->route('admin.modules.questions.index', [$module, $type])
            ->with('status', count($ids).' soal berhasil dihapus.');
    }

    // FR-A05, AC-23, AC-42
    public function updateSettings(
        UpdateQuestionSettingsRequest $request,
        Module $module,
    ): RedirectResponse {
        $module->update($request->validated());

        return redirect()->route('admin.modules.questions.index', [$module, 'pre'])
            ->with('status', 'Pengaturan tes berhasil disimpan.');
    }

    private function ensureValidType(string $type): void
    {
        abort_unless(in_array($type, ['pre', 'post'], true), 404);
    }

    private function assertQuestionType(string $type, TestQuestion $question): void
    {
        $this->ensureValidType($type);
        abort_unless($question->type === $type, 404);
    }

    private function sanitizeQuestionText(array $data, Module $module): array
    {
        foreach (['question_text', 'explanation'] as $field) {
            $data[$field] = $this->questionHtmlSanitizer->sanitize($data[$field], $module);
        }

        return $data;
    }

    // FR-A05, PS-30: keep configured attempts within the remaining bank after destructive changes.
    private function reduceConfiguredQuestionCount(Module $module, string $type, int $availableCount): void
    {
        if ($availableCount === 0) {
            return;
        }

        $setting = $type === 'pre' ? 'pre_question_count' : 'post_question_count';
        if ($module->{$setting} !== null && $module->{$setting} > $availableCount) {
            $module->update([$setting => $availableCount]);
        }
    }
}
