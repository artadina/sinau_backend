<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\BulkStoreUnitQuizzesRequest;
use App\Http\Requests\Admin\StoreUnitQuizRequest;
use App\Http\Requests\Admin\UpdateUnitQuizRequest;
use App\Models\Module;
use App\Models\Unit;
use App\Models\UnitQuiz;
use App\Services\QuestionHtmlSanitizer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class UnitQuizController extends Controller
{
    public function __construct(private readonly QuestionHtmlSanitizer $questionHtmlSanitizer) {}

    // FR-A11, AB-12
    public function index(Unit $unit): View
    {
        $quizzes = $unit->quizzes()->orderBy('id')->get();
        $module = $unit->module;
        foreach ($quizzes as $quiz) {
            $quiz->setAttribute('question_text_html', $this->questionHtmlSanitizer->sanitize($quiz->question_text, $module));
            $quiz->setAttribute('explanation_html', $this->questionHtmlSanitizer->sanitize($quiz->explanation, $module));
        }

        return view('admin.quizzes.index', [
            'unit' => $unit,
            'module' => $module,
            'quizzes' => $quizzes,
            'clearImportedQuestions' => session('question-imported', false),
        ]);
    }

    // FR-A11, AC-59: render the review page for locally parsed unit-quiz CSV rows.
    public function import(Unit $unit, Request $request): View
    {
        $importMode = in_array($request->query('mode'), ['append', 'replace'], true)
            ? $request->query('mode')
            : 'append';

        return view('admin.quizzes.import', [
            'unit' => $unit,
            'module' => $unit->module,
            'importMode' => $importMode,
            'existingCount' => $unit->quizzes()->count(),
            'existingQuestionTexts' => $unit->quizzes()->pluck('question_text'),
        ]);
    }

    // FR-A11
    public function create(Unit $unit): View
    {
        return view('admin.quizzes.form', [
            'unit' => $unit,
            'module' => $unit->module,
            'quiz' => new UnitQuiz([
                'question_format' => 'multiple_choice',
                'options' => ['A' => '', 'B' => ''],
                'correct_keys' => ['A'],
            ]),
        ]);
    }

    // FR-A11, AC-42
    public function store(StoreUnitQuizRequest $request, Unit $unit): RedirectResponse
    {
        $data = $request->validated();
        $data = $this->sanitizeQuestionText($data, $unit->module);
        $data['correct_key'] = $data['correct_keys'][0];
        $blocked = DB::transaction(function () use ($unit, $data): bool {
            $lockedUnit = Unit::query()->lockForUpdate()->findOrFail($unit->id);
            $count = $lockedUnit->quizzes()->count();

            if ($lockedUnit->module()->value('status') === 'published' && $count >= 5) {
                return true;
            }

            $lockedUnit->quizzes()->create($data);

            return false;
        });

        if ($blocked) {
            return redirect()->route('admin.units.quizzes.index', $unit)
                ->with('error', "Unit '{$unit->title}' sudah memiliki 5 soal kuis; modul terbit tidak dapat ditambah menjadi lebih dari 5.");
        }

        return redirect()->route('admin.units.quizzes.index', $unit)
            ->with('status', 'Soal kuis berhasil ditambahkan.');
    }

    // FR-A11, AC-59: save a reviewed unit-quiz batch atomically.
    public function storeBulk(BulkStoreUnitQuizzesRequest $request, Unit $unit): RedirectResponse
    {
        $validated = $request->validated();
        $importMode = $validated['import_mode'];
        if ($validated['source'] !== 'csv' && $importMode !== 'append') {
            throw ValidationException::withMessages([
                'import_mode' => 'Mode Ganti semua hanya tersedia untuk impor CSV.',
            ]);
        }
        $questions = array_map(
            fn (array $question): array => $this->sanitizeQuestionText($question, $unit->module),
            $validated['questions'],
        );

        DB::transaction(function () use ($unit, $questions, $validated, $importMode): void {
            $lockedUnit = Unit::query()->lockForUpdate()->findOrFail($unit->id);
            $lockedModule = Module::query()->lockForUpdate()->findOrFail($lockedUnit->module_id);
            abort_unless(in_array($lockedModule->status, ['draft', 'revision_required'], true), 403);
            $count = $lockedUnit->quizzes()->count();
            $finalCount = $importMode === 'replace' ? count($questions) : $count + count($questions);

            if ($validated['source'] === 'csv' && ($finalCount < 3 || $finalCount > 5)) {
                throw ValidationException::withMessages([
                    'questions' => $importMode === 'replace'
                        ? 'Mode Ganti semua harus menghasilkan 3 sampai 5 soal kuis unit.'
                        : 'Jumlah soal kuis setelah ditambahkan harus tetap 3 sampai 5.',
                ]);
            }

            if ($importMode === 'replace') {
                $lockedUnit->quizzes()->delete();
            }

            foreach ($questions as $question) {
                $question['correct_key'] = $question['correct_keys'][0];
                $lockedUnit->quizzes()->create($question);
            }
        });

        return redirect()->route('admin.units.quizzes.index', $unit)
            ->with('status', $importMode === 'replace'
                ? count($questions).' soal berhasil mengganti kuis unit.'
                : count($questions).' soal berhasil ditambahkan.')
            ->with('question-imported', $validated['source'] === 'csv');
    }

    // FR-A11
    public function edit(Unit $unit, UnitQuiz $quiz): View
    {
        return view('admin.quizzes.form', [
            'unit' => $unit,
            'module' => $unit->module,
            'quiz' => $quiz,
        ]);
    }

    // FR-A11, AC-42
    public function update(UpdateUnitQuizRequest $request, Unit $unit, UnitQuiz $quiz): RedirectResponse
    {
        $data = $request->validated();
        $data = $this->sanitizeQuestionText($data, $unit->module);
        $data['correct_key'] = $data['correct_keys'][0];
        $quiz->update($data);

        return redirect()->route('admin.units.quizzes.index', $unit)
            ->with('status', 'Soal kuis berhasil diperbarui.');
    }

    // FR-A11, EC-08
    public function destroy(Unit $unit, UnitQuiz $quiz): RedirectResponse
    {
        $error = DB::transaction(function () use ($unit, $quiz): ?string {
            $lockedUnit = Unit::query()->lockForUpdate()->findOrFail($unit->id);
            $lockedQuiz = $lockedUnit->quizzes()->lockForUpdate()->findOrFail($quiz->id);
            $count = $lockedUnit->quizzes()->count();

            if ($lockedUnit->module()->value('status') === 'published' && $count - 1 < 3) {
                return "Soal tidak dapat dihapus karena unit '{$lockedUnit->title}' harus memiliki minimal 3 soal kuis selama modul terbit.";
            }

            $lockedQuiz->delete();

            return null;
        });

        if ($error !== null) {
            return redirect()->route('admin.units.quizzes.index', $unit)->with('error', $error);
        }

        return redirect()->route('admin.units.quizzes.index', $unit)
            ->with('status', 'Soal kuis berhasil dihapus.');
    }

    // FR-A11, PS-30: delete selected unit-quiz rows atomically without applying Quality Gate minimums.
    public function destroyBulk(Request $request, Unit $unit): RedirectResponse
    {
        $ids = $request->validate([
            'question_ids' => ['required', 'array', 'list', 'min:1'],
            'question_ids.*' => ['required', 'integer', 'distinct'],
        ])['question_ids'];

        DB::transaction(function () use ($unit, $ids): void {
            $lockedUnit = Unit::query()->lockForUpdate()->findOrFail($unit->id);
            $lockedModule = Module::query()->lockForUpdate()->findOrFail($lockedUnit->module_id);
            abort_unless(in_array($lockedModule->status, ['draft', 'revision_required'], true), 403);
            $quizzes = $lockedUnit->quizzes()->whereIn('id', $ids)->lockForUpdate()->get();
            abort_unless($quizzes->count() === count($ids), 404);
            $quizzes->each->delete();
        });

        return redirect()->route('admin.units.quizzes.index', $unit)
            ->with('status', count($ids).' soal berhasil dihapus.');
    }

    private function sanitizeQuestionText(array $data, Module $module): array
    {
        foreach (['question_text', 'explanation'] as $field) {
            $data[$field] = $this->questionHtmlSanitizer->sanitize($data[$field], $module);
        }

        return $data;
    }
}
