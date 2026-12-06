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
use Illuminate\Support\Facades\DB;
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
    public function import(Unit $unit): View
    {
        return view('admin.quizzes.import', [
            'unit' => $unit,
            'module' => $unit->module,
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
                'options' => ['A' => '', 'B' => '', 'C' => ''],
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
        $questions = array_map(
            fn (array $question): array => $this->sanitizeQuestionText($question, $unit->module),
            $validated['questions'],
        );

        $blocked = DB::transaction(function () use ($unit, $questions): bool {
            $lockedUnit = Unit::query()->lockForUpdate()->findOrFail($unit->id);
            $count = $lockedUnit->quizzes()->count();

            if ($lockedUnit->module()->value('status') === 'published' && $count + count($questions) > 5) {
                return true;
            }

            foreach ($questions as $question) {
                $question['correct_key'] = $question['correct_keys'][0];
                $lockedUnit->quizzes()->create($question);
            }

            return false;
        });

        if ($blocked) {
            return redirect()->route('admin.units.quizzes.index', $unit)
                ->with('error', "Unit '{$unit->title}' sudah memiliki 5 soal kuis; modul terbit tidak dapat ditambah menjadi lebih dari 5.");
        }

        return redirect()->route('admin.units.quizzes.index', $unit)
            ->with('status', count($questions).' soal berhasil ditambahkan.')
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

    private function sanitizeQuestionText(array $data, Module $module): array
    {
        foreach (['question_text', 'explanation'] as $field) {
            $data[$field] = $this->questionHtmlSanitizer->sanitize($data[$field], $module);
        }

        return $data;
    }
}
