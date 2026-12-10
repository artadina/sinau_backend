<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Module;
use App\Models\TestAttempt;
use App\Models\TestQuestion;
use App\Models\Unit;
use App\Models\UnitQuiz;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminQuestionManagementTest extends TestCase
{
    use RefreshDatabase;

    // FR-A05, PS-30: only the module owner can manage test banks and settings.
    public function test_admin_can_manage_only_owned_pre_post_banks_and_settings(): void
    {
        $admin = $this->admin();
        $module = $this->module($admin);
        $anotherAdmin = $this->admin();

        $this->actingAs($admin)
            ->get(route('admin.modules.questions.index', [$module, 'pre']))
            ->assertOk()
            ->assertSee('Pre-test')
            ->assertSee('Post-test')
            ->assertSee('Tambah kartu soal')
            ->assertSee('Pilih file CSV')
            ->assertSee('Template CSV')
            ->assertSee('<dialog', false)
            ->assertSee(route('admin.modules.questions.import', [$module, 'pre']), false);

        $this->post(route('admin.modules.questions.store', [$module, 'pre']), $this->questionData([
            'type' => 'pre',
            'question_text' => 'Soal Pre-test 1',
        ]))->assertRedirect(route('admin.modules.questions.index', [$module, 'pre']));
        $preQuestion = $module->testQuestions()->where('question_text', 'Soal Pre-test 1')->firstOrFail();
        $this->createTestQuestion($module, 'pre', 'Soal Pre-test 2');
        $this->createTestQuestion($module, 'pre', 'Soal Pre-test 3');
        $this->createTestQuestion($module, 'post', 'Soal Post-test 1');

        $this->put(route('admin.modules.questions.settings', $module), [
            'pre_question_count' => 4,
            'post_question_count' => 1,
            'shuffle_questions' => 1,
        ])->assertSessionHasErrors([
            'pre_question_count' => 'Jumlah soal Pre-test tidak boleh melebihi jumlah soal di bank.',
        ]);

        $this->actingAs($anotherAdmin)
            ->put(route('admin.modules.questions.settings', $module), [
                'pre_question_count' => 2,
                'post_question_count' => 1,
                'shuffle_questions' => 1,
            ])
            ->assertNotFound();

        $this->assertDatabaseHas('modules', [
            'id' => $module->id,
            'pre_question_count' => null,
            'post_question_count' => null,
            'shuffle_questions' => null,
        ]);

        $this->actingAs($admin);
        $this->put(route('admin.modules.questions.update', [$module, 'pre', $preQuestion]), $this->questionData([
            'question_text' => '<p>Soal Pre-test <b>diperbarui</b></p>',
            'type' => 'pre',
        ]))->assertRedirect(route('admin.modules.questions.index', [$module, 'pre']));

        $this->assertDatabaseHas('test_questions', [
            'id' => $preQuestion->id,
            'question_text' => 'Soal Pre-test diperbarui',
        ]);

        $this->delete(route('admin.modules.questions.destroy', [$module, 'pre', $preQuestion]))
            ->assertSessionHas('status', 'Soal berhasil dihapus.');

        $remainingPreQuestion = $module->testQuestions()->where('type', 'pre')->firstOrFail();
        $this->delete(route('admin.modules.questions.destroy', [$module, 'pre', $remainingPreQuestion]))
            ->assertSessionHas('status', 'Soal berhasil dihapus.');
        $this->assertSame(1, $module->testQuestions()->where('type', 'pre')->count());
    }

    // FR-A05, PS-30: bulk deletion is atomic, may leave a bank below its gate, and preserves scores.
    public function test_admin_can_bulk_delete_bank_questions_without_changing_attempt_scores(): void
    {
        $admin = $this->admin();
        $module = $this->module($admin, ['pre_question_count' => 3]);
        $first = $this->createTestQuestion($module, 'pre', 'Soal bank satu');
        $second = $this->createTestQuestion($module, 'pre', 'Soal bank dua');
        $foreign = $this->createTestQuestion($this->module($this->admin()), 'pre', 'Soal bank lain');
        $learner = User::factory()->create(['role' => Role::Learner->value]);
        $attempt = TestAttempt::query()->create([
            'user_id' => $learner->id,
            'module_id' => $module->id,
            'type' => 'pre',
            'score' => 75,
            'completed_at' => now(),
        ]);

        $this->actingAs($admin)
            ->delete(route('admin.modules.questions.bulk-destroy', [$module, 'pre']), [
                'question_ids' => [$first->id, $foreign->id],
            ])
            ->assertNotFound();
        $this->assertDatabaseHas('test_questions', ['id' => $first->id]);
        $this->assertDatabaseHas('test_questions', ['id' => $second->id]);

        $module->update(['status' => 'submitted']);
        $this->delete(route('admin.modules.questions.bulk-destroy', [$module, 'pre']), [
            'question_ids' => [$first->id, $second->id],
        ])->assertForbidden();
        $module->update(['status' => 'revision_required']);
        $this->delete(route('admin.modules.questions.bulk-destroy', [$module, 'pre']), [
            'question_ids' => [$first->id, $second->id],
        ])->assertSessionHas('status', '2 soal berhasil dihapus.');

        $this->assertSame(0, $module->testQuestions()->where('type', 'pre')->count());
        $this->assertDatabaseHas('test_attempts', [
            'id' => $attempt->id,
            'score' => 75,
        ]);
        $this->assertSame(3, $module->fresh()->pre_question_count);
        $checks = app(\App\Services\ModuleQualityGate::class)->inspect($module->fresh());
        $this->assertFalse($checks['PS-14']['passed']);
    }

    // FR-A05, FR-A11, AC-42: question errors are validated and reported in Indonesian.
    public function test_question_forms_validate_required_choices_and_correct_key(): void
    {
        $admin = $this->admin();
        $module = $this->module($admin);

        $this->actingAs($admin)
            ->get(route('admin.modules.questions.create', [$module, 'pre']))
            ->assertOk()
            ->assertSee('Teks soal')
            ->assertSee('Format soal')
            ->assertSee('Checkbox')
            ->assertSee('Pilihan A')
            ->assertSee('Opsional')
            ->assertSee('name="question_text"', false)
            ->assertDontSee('data-question-add-image', false);

        $this->post(route('admin.modules.questions.store', [$module, 'pre']), [
            'type' => 'pre',
            'question_text' => '',
            'options' => ['A' => 'Satu', 'B' => 'Dua'],
            'correct_key' => 'C',
            'explanation' => '',
        ])->assertSessionHasErrors(['question_text', 'correct_keys.0', 'explanation']);

        $this->post(route('admin.modules.questions.store', [$module, 'pre']), $this->questionData([
            'type' => 'pre',
            'correct_keys' => ['D'],
        ]))->assertSessionHasErrors(['correct_keys.0']);
    }

    // FR-A05, FR-A11: all question formats are stored with their answer keys.
    public function test_admin_can_create_all_question_formats_for_tests_and_unit_quizzes(): void
    {
        $admin = $this->admin();
        $module = $this->module($admin);
        $unit = $this->unit($module);

        $this->actingAs($admin)
            ->post(route('admin.modules.questions.store', [$module, 'pre']), $this->questionData([
                'type' => 'pre',
                'question_format' => 'checkbox',
                'question_text' => '<p>Soal <b>teks</b></p>',
                'options' => ['A' => 'A &amp; B', 'B' => 'Pilihan B', 'C' => 'Pilihan C'],
                'correct_keys' => ['A', 'C'],
            ]))
            ->assertRedirect(route('admin.modules.questions.index', [$module, 'pre']));

        $checkbox = $module->testQuestions()->firstOrFail();
        $this->assertSame('checkbox', $checkbox->question_format);
        $this->assertSame(['A', 'C'], $checkbox->answer_keys);
        $this->assertSame('Soal teks', $checkbox->question_text);
        $this->assertSame('A & B', $checkbox->options['A']);

        $this->post(route('admin.modules.questions.store', [$module, 'post']), $this->questionData([
            'type' => 'post',
            'question_format' => 'true_false',
            'options' => ['A' => 'Input palsu', 'B' => 'Input palsu', 'C' => 'Tidak berlaku'],
            'correct_keys' => ['B'],
        ]))->assertRedirect(route('admin.modules.questions.index', [$module, 'post']));

        $trueFalse = $module->testQuestions()->where('type', 'post')->firstOrFail();
        $this->assertSame('true_false', $trueFalse->question_format);
        $this->assertSame(['A' => 'Benar', 'B' => 'Salah'], $trueFalse->options);
        $this->assertSame(['B'], $trueFalse->answer_keys);

        $this->post(route('admin.units.quizzes.store', $unit), $this->questionData([
            'question_format' => 'checkbox',
            'question_text' => '<p>Kuis<br>baris</p>',
            'correct_keys' => ['B', 'C'],
        ]))->assertRedirect(route('admin.units.quizzes.index', $unit));

        $quiz = $unit->quizzes()->firstOrFail();
        $this->assertSame('checkbox', $quiz->question_format);
        $this->assertSame(['B', 'C'], $quiz->answer_keys);
        $this->assertSame("Kuis\nbaris", $quiz->question_text);

        $this->post(route('admin.units.quizzes.store', $unit), $this->questionData([
            'question_format' => 'true_false',
            'correct_keys' => ['A'],
        ]))->assertRedirect(route('admin.units.quizzes.index', $unit));

        $trueFalseQuiz = $unit->quizzes()->where('question_format', 'true_false')->firstOrFail();
        $this->assertSame(['A' => 'Benar', 'B' => 'Salah'], $trueFalseQuiz->options);
        $this->assertSame(['A'], $trueFalseQuiz->answer_keys);
    }

    // FR-A05, FR-A11: question text is plain while private image uploads remain access controlled.
    public function test_question_image_upload_is_private_and_html_is_not_saved_in_question_text(): void
    {
        Storage::fake('local');

        $admin = $this->admin();
        $module = $this->module($admin);
        $response = $this->actingAs($admin)->postJson(
            route('admin.modules.question-images.store', $module),
            ['image' => $this->pngFile()],
        );

        $response->assertCreated()->assertJsonStructure(['url', 'alt']);
        $imageUrl = $response->json('url');
        $image = basename(parse_url($imageUrl, PHP_URL_PATH));
        Storage::disk('local')->assertExists("question-images/{$module->id}/{$image}");
        $imageResponse = $this->get($imageUrl)->assertOk();
        $cacheControl = $imageResponse->headers->get('Cache-Control');
        $this->assertStringContainsString('private', $cacheControl);
        $this->assertStringContainsString('no-store', $cacheControl);
        $this->assertStringNotContainsString('public', $cacheControl);

        $question = $this->questionData([
            'type' => 'pre',
            'question_text' => '<p>Perhatikan gambar.</p><img src="'.$imageUrl.'" alt="diagram">'
                .'<img src="https://untrusted.example/image.jpg" alt="remote">',
        ]);
        $this->post(route('admin.modules.questions.store', [$module, 'pre']), $question)
            ->assertRedirect(route('admin.modules.questions.index', [$module, 'pre']));

        $storedQuestion = $module->testQuestions()->firstOrFail();
        $this->assertSame('Perhatikan gambar.', $storedQuestion->question_text);

        $this->get(route('admin.modules.questions.index', [$module, 'pre']))
            ->assertOk()
            ->assertSee('Perhatikan gambar.')
            ->assertDontSee('<img', false);

        $otherAdmin = $this->admin();
        $this->actingAs($otherAdmin)->get($imageUrl)->assertNotFound();

        $learner = User::factory()->create(['role' => Role::Learner->value]);
        $this->actingAs($learner)->get($imageUrl)->assertNotFound();

        $module->update([
            'status' => 'published',
            'active_from' => today(),
            'active_until' => today()->addDay(),
        ]);
        $this->actingAs($learner)->get($imageUrl)->assertNotFound();
    }

    // FR-A05, FR-A11: keep private image upload validation explicit.
    public function test_question_image_upload_validates_format_and_file_size(): void
    {
        Storage::fake('local');
        $admin = $this->admin();
        $module = $this->module($admin);
        $this->actingAs($admin);

        $this->postJson(route('admin.modules.question-images.store', $module), [
            'image' => UploadedFile::fake()->create('not-an-image.gif', 10, 'image/gif'),
        ])->assertUnprocessable();

        $this->postJson(route('admin.modules.question-images.store', $module), [
            'image' => $this->pngFile('too-large.png', 10 * 1024 * 1024),
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['image'])
            ->assertJsonPath('errors.image.0', 'Gambar soal maksimal 10 MB.');

        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    // FR-A05, FR-A11, AC-42: checkbox accepts multiple keys; single-answer formats reject them.
    public function test_question_formats_validate_answer_key_cardinality(): void
    {
        $admin = $this->admin();
        $module = $this->module($admin);

        $this->actingAs($admin)
            ->post(route('admin.modules.questions.store', [$module, 'pre']), $this->questionData([
                'type' => 'pre',
                'question_format' => 'multiple_choice',
                'correct_keys' => ['A', 'B'],
            ]))
            ->assertSessionHasErrors(['correct_keys']);

        $this->post(route('admin.modules.questions.store', [$module, 'pre']), $this->questionData([
            'type' => 'pre',
            'question_format' => 'checkbox',
            'correct_keys' => ['A', 'Z'],
        ]))->assertSessionHasErrors(['correct_keys.1']);
    }

    // PS-16, FR-A05, FR-A11: multiple-choice accepts exactly two options in both authoring flows.
    public function test_multiple_choice_accepts_two_options_for_test_and_unit_quiz_questions(): void
    {
        $admin = $this->admin();
        $module = $this->module($admin);
        $unit = $this->unit($module);
        $twoOptions = [
            'options' => ['A' => 'Pilihan pertama', 'B' => 'Pilihan kedua'],
            'correct_keys' => ['B'],
        ];

        $this->actingAs($admin)
            ->post(route('admin.modules.questions.store', [$module, 'pre']), $this->questionData($twoOptions + ['type' => 'pre']))
            ->assertRedirect(route('admin.modules.questions.index', [$module, 'pre']));

        $this->post(route('admin.units.quizzes.store', $unit), $this->questionData($twoOptions))
            ->assertRedirect(route('admin.units.quizzes.index', $unit));

        $this->post(route('admin.modules.questions.store', [$module, 'pre']), $this->questionData([
            'options' => ['A' => 'Satu'],
        ]))->assertSessionHasErrors(['options', 'options.B']);

        $this->post(route('admin.modules.questions.store', [$module, 'pre']), $this->questionData([
            'options' => ['A' => 'Satu', 'B' => 'Dua', 'C' => '', 'D' => 'Empat'],
        ]))->assertSessionHasErrors(['options']);

        $this->assertSame(
            ['A' => 'Pilihan pertama', 'B' => 'Pilihan kedua'],
            $module->testQuestions()->firstOrFail()->options,
        );
        $this->assertSame(
            ['A' => 'Pilihan pertama', 'B' => 'Pilihan kedua'],
            $unit->quizzes()->firstOrFail()->options,
        );
    }

    // FR-A05, AC-42: batch saves are all-or-nothing and derive test type from the selected tab.
    public function test_admin_can_save_multiple_test_questions_atomically(): void
    {
        $admin = $this->admin();
        $module = $this->module($admin);

        $this->actingAs($admin)
            ->post(route('admin.modules.questions.bulk', [$module, 'pre']), [
                'source' => 'manual',
                'questions' => [
                    $this->questionData([
                        'question_text' => '<p>Soal batch <b>satu</b></p>',
                        'options' => ['A' => 'Satu &amp; dua', 'B' => 'Jawaban lain'],
                        'explanation' => '<p>Periksa <b>lagi</b>.</p>',
                    ]),
                    $this->questionData([
                        'question_text' => 'Soal batch dua',
                        'options' => [
                            'A' => 'Satu',
                            'B' => 'Dua',
                            'C' => 'Tiga',
                            'D' => '',
                        ],
                        'correct_key' => 'C',
                    ]),
                    $this->questionData([
                        'question_text' => 'Soal checkbox',
                        'question_format' => 'checkbox',
                        'correct_keys' => ['A', 'C'],
                    ]),
                ],
            ])
            ->assertRedirect(route('admin.modules.questions.index', [$module, 'pre']))
            ->assertSessionHas('status', '3 soal berhasil ditambahkan.');

        $this->assertDatabaseCount('test_questions', 3);
        $this->assertDatabaseHas('test_questions', [
            'module_id' => $module->id,
            'type' => 'pre',
            'question_text' => 'Soal batch dua',
        ]);
        $this->assertSame('Soal batch satu', $module->testQuestions()->firstOrFail()->question_text);
        $this->assertSame('Satu & dua', $module->testQuestions()->firstOrFail()->options['A']);
        $this->assertSame('Periksa lagi.', $module->testQuestions()->firstOrFail()->explanation);
        $this->assertSame(
            ['A', 'C'],
            $module->testQuestions()->where('question_text', 'Soal checkbox')->firstOrFail()->answer_keys,
        );

        $this->post(route('admin.modules.questions.bulk', [$module, 'post']), [
            'source' => 'manual',
            'questions' => [
                $this->questionData(['question_text' => 'Soal valid']),
                $this->questionData([
                    'question_text' => '',
                    'correct_key' => 'D',
                ]),
            ],
        ])->assertSessionHasErrors(['questions.1.question_text', 'questions.1.correct_keys.0']);

        $this->assertDatabaseCount('test_questions', 3);
    }

    // FR-A05, PS-30: replace mode is atomic and reduces configured test count when the bank shrinks.
    public function test_test_bank_csv_replace_reduces_settings_and_validation_keeps_old_questions(): void
    {
        $admin = $this->admin();
        $module = $this->module($admin, [
            'pre_question_count' => 4,
            'post_question_count' => 3,
        ]);
        $old = collect(range(1, 4))->map(
            fn ($number) => $this->createTestQuestion($module, 'pre', "Soal lama {$number}"),
        );
        $postQuestion = $this->createTestQuestion($module, 'post', 'Soal Post-test tetap');

        $this->actingAs($admin)
            ->post(route('admin.modules.questions.bulk', [$module, 'pre']), [
                'source' => 'csv',
                'import_mode' => 'replace',
                'csv_lines' => [0 => 2, 1 => 3],
                'questions' => [
                    $this->questionData(['question_text' => 'Soal baru satu']),
                    $this->questionData(['question_text' => 'Soal baru dua']),
                ],
            ])
            ->assertRedirect(route('admin.modules.questions.index', [$module, 'pre']))
            ->assertSessionHas('status', '2 soal berhasil mengganti bank soal.');

        foreach ($old as $question) {
            $this->assertDatabaseMissing('test_questions', ['id' => $question->id]);
        }
        $this->assertSame(2, $module->fresh()->pre_question_count);
        $this->assertDatabaseHas('test_questions', ['id' => $postQuestion->id]);

        $this->post(route('admin.modules.questions.bulk', [$module, 'pre']), [
            'source' => 'csv',
            'import_mode' => 'replace',
            'csv_lines' => [0 => 2, 1 => 3],
            'questions' => [
                $this->questionData(['question_text' => 'Calon soal valid']),
                $this->questionData(['question_text' => 'Calon soal invalid', 'explanation' => '']),
            ],
        ])->assertSessionHasErrors(['questions.1.explanation']);
        $this->assertSame(['Soal baru satu', 'Soal baru dua'], $module->testQuestions()
            ->where('type', 'pre')->orderBy('id')->pluck('question_text')->all());
        $this->assertSame(2, $module->fresh()->pre_question_count);
    }

    // FR-A05, AC-48: CSV review has a dedicated Admin page isolated from the existing question list.
    public function test_csv_review_page_is_separate_and_admin_only(): void
    {
        $admin = $this->admin();
        $module = $this->module($admin);

        $this->actingAs($admin)
            ->get(route('admin.modules.questions.index', [$module, 'pre']))
            ->assertOk()
            ->assertSee('Tambahkan ke soal yang ada')
            ->assertSee('Ganti semua soal');

        $this->get(route('admin.modules.questions.import', [$module, 'pre']))
            ->assertOk()
            ->assertSee('Pratinjau Impor CSV')
            ->assertSee('Soal untuk ditambahkan')
            ->assertSee('Tambahkan ke soal yang ada mempertahankan soal lama')
            ->assertSee('Baris error')
            ->assertSee('question_format')
            ->assertSee('A|C')
            ->assertSee('Benar/Salah')
            ->assertDontSee('Tambah beberapa soal sekaligus');

        $this->get(route('admin.modules.questions.import', [$module, 'pre']).'?mode=replace')
            ->assertOk()
            ->assertSee('Soal pengganti')
            ->assertSee('Ganti semua akan menghapus soal lama di tab ini setelah validasi berhasil');

        foreach ([Role::Learner, Role::Superadmin] as $role) {
            $user = User::factory()->create(['role' => $role->value]);
            $this->actingAs($user)
                ->get(route('admin.modules.questions.import', [$module, 'pre']))
                ->assertForbidden();
        }
    }

    // PS-30: published question banks cannot be edited in place.
    public function test_published_question_banks_are_locked_for_admin_edits(): void
    {
        $admin = $this->admin();
        $module = $this->module($admin, ['status' => 'published']);
        $unit = $this->unit($module);
        $question = $this->createTestQuestion($module, 'pre', 'Soal tersimpan');
        $this->assertSame('published', $module->fresh()->status);

        $this->actingAs($admin)
            ->put(route('admin.modules.questions.update', [$module, 'pre', $question]), $this->questionData([
                'question_text' => 'Soal diubah',
                'type' => 'pre',
            ]))
            ->assertForbidden();

        $this->actingAs($admin)
            ->get(route('admin.units.quizzes.create', $unit))
            ->assertForbidden();
        $this->delete(route('admin.units.quizzes.destroy', [$unit, $this->createQuiz($unit, 'Kuis tersimpan')]))
            ->assertForbidden();
    }

    // PS-30: all quiz changes on published modules require a separate revision.
    public function test_admin_cannot_delete_quiz_from_published_module(): void
    {
        $admin = $this->admin();
        $module = $this->module($admin);
        $unit = $this->unit($module);
        $firstQuiz = $this->createQuiz($unit, 'Soal kuis 1');
        $module->update(['status' => 'published']);

        $this->actingAs($admin)
            ->assertAuthenticatedAs($admin);
        $this->delete(route('admin.units.quizzes.destroy', [$unit, $firstQuiz]))
            ->assertForbidden();

        $this->assertSame(1, $unit->quizzes()->count());
    }

    // FR-A11, AC-42: Admin can add, edit, and delete unit quiz questions.
    public function test_admin_can_create_update_and_delete_a_unit_quiz(): void
    {
        $admin = $this->admin();
        $module = $this->module($admin);
        $unit = $this->unit($module);

        $this->actingAs($admin)
            ->get(route('admin.units.quizzes.index', $unit))
            ->assertOk()
            ->assertSee('Belum ada soal kuis');
        $this->get(route('admin.units.quizzes.create', $unit))->assertOk();

        $this->post(route('admin.units.quizzes.store', $unit), $this->questionData())
            ->assertRedirect(route('admin.units.quizzes.index', $unit))
            ->assertSessionHas('status', 'Soal kuis berhasil ditambahkan.');
        $quiz = $unit->quizzes()->firstOrFail();

        $this->get(route('admin.units.quizzes.edit', [$unit, $quiz]))->assertOk();
        $this->put(route('admin.units.quizzes.update', [$unit, $quiz]), $this->questionData([
            'question_text' => 'Soal kuis diperbarui',
        ]))->assertRedirect(route('admin.units.quizzes.index', $unit));
        $this->assertDatabaseHas('unit_quizzes', [
            'id' => $quiz->id,
            'question_text' => 'Soal kuis diperbarui',
        ]);

        $this->delete(route('admin.units.quizzes.destroy', [$unit, $quiz]))
            ->assertSessionHas('status', 'Soal kuis berhasil dihapus.');
        $this->assertDatabaseMissing('unit_quizzes', ['id' => $quiz->id]);
    }

    // FR-A11, AC-59, AC-60: CSV quiz batches save plain text and preserve entities, comparisons, and line breaks.
    public function test_admin_can_import_unit_quiz_batch_and_store_plain_text(): void
    {
        $admin = $this->admin();
        $module = $this->module($admin);
        $unit = $this->unit($module);

        $this->actingAs($admin)
            ->get(route('admin.units.quizzes.index', $unit))
            ->assertOk()
            ->assertSee('Pilih file CSV')
            ->assertSee('Template CSV')
            ->assertSee('Tambah kartu soal')
            ->assertSee(route('admin.units.quizzes.import', $unit), false);

        $this->get(route('admin.units.quizzes.import', $unit))
            ->assertOk()
            ->assertSee('Pratinjau Impor CSV')
            ->assertSee('Soal untuk ditambahkan')
            ->assertSee('A|C');

        $this->post(route('admin.units.quizzes.bulk', $unit), [
            'source' => 'csv',
            'questions' => [
                $this->questionData([
                    'question_text' => '<p>Soal <b>tebal</b> &amp; aman<br>5 &lt; 10</p>',
                    'options' => ['A' => 'A &amp; B', 'B' => 'Pilihan kedua', 'C' => 'Pilihan ketiga'],
                    'explanation' => '<p>Baris <b>pertama</b><br>5 &lt; 10</p>',
                ]),
                $this->questionData([
                    'question_text' => '<p>Soal kedua</p>',
                    'question_format' => 'checkbox',
                    'correct_keys' => ['A', 'C'],
                ]),
                $this->questionData(['question_text' => 'Soal ketiga']),
            ],
        ])->assertRedirect(route('admin.units.quizzes.index', $unit))
            ->assertSessionHas('status', '3 soal berhasil ditambahkan.')
            ->assertSessionHas('question-imported', true);

        $this->assertDatabaseCount('unit_quizzes', 3);
        $this->assertDatabaseHas('unit_quizzes', [
            'unit_id' => $unit->id,
            'question_text' => "Soal tebal & aman\n5 < 10",
            'explanation' => "Baris pertama\n5 < 10",
        ]);
        $firstQuiz = $unit->quizzes()->orderBy('id')->firstOrFail();
        $this->assertSame('A & B', $firstQuiz->options['A']);
        $this->assertSame(
            ['A', 'C'],
            $unit->quizzes()->where('question_format', 'checkbox')->firstOrFail()->answer_keys,
        );

        $this->get(route('admin.units.quizzes.index', $unit))
            ->assertOk()
            ->assertSee('Soal tebal & aman')
            ->assertDontSee('<strong>Soal tebal', false);

        $this->post(route('admin.units.quizzes.bulk', $unit), [
            'source' => 'manual',
            'questions' => [
                $this->questionData([
                    'question_text' => '<p>Kuis <b>manual</b></p>',
                    'explanation' => '5 &lt; 10',
                ]),
            ],
        ])->assertRedirect(route('admin.units.quizzes.index', $unit));
        $this->assertDatabaseHas('unit_quizzes', [
            'unit_id' => $unit->id,
            'question_text' => 'Kuis manual',
            'explanation' => '5 < 10',
        ]);

        $this->post(route('admin.units.quizzes.bulk', $unit), [
            'source' => 'manual',
            'questions' => [
                $this->questionData(['question_text' => 'Soal valid']),
                $this->questionData(['question_text' => '']),
            ],
        ])->assertSessionHasErrors(['questions.1.question_text']);

        $this->assertDatabaseCount('unit_quizzes', 4);
    }

    // FR-A05, FR-A11, AC-62: dry-run reports legacy changes without mutating either question table.
    public function test_question_cleanup_command_dry_run_does_not_change_data_and_apply_cleans_both_tables(): void
    {
        $admin = $this->admin();
        $module = $this->module($admin);
        $unit = $this->unit($module);
        $testQuestion = $this->createTestQuestion($module, 'pre', '<p>Bank <b>lama</b></p>');
        $quiz = $this->createQuiz($unit, '<p>Kuis lama</p>');
        $testQuestion->update([
            'options' => ['A' => 'A &amp; B', 'B' => 'Pilihan B', 'C' => 'Pilihan C'],
            'explanation' => '<p>Bahas<br>baris</p>',
        ]);
        $quiz->update(['options' => ['A' => 'Satu <b>tebal</b>', 'B' => 'Pilihan B', 'C' => 'Pilihan C']]);

        $this->assertSame(0, \Illuminate\Support\Facades\Artisan::call('questions:clean-plain-text', [
            '--dry-run' => true,
        ]));
        $output = \Illuminate\Support\Facades\Artisan::output();
        $this->assertStringContainsString('Baris soal berubah: 2', $output);
        $this->assertStringContainsString('=>', $output);
        $this->assertDatabaseHas('test_questions', [
            'id' => $testQuestion->id,
            'question_text' => '<p>Bank <b>lama</b></p>',
        ]);
        $this->assertDatabaseHas('unit_quizzes', [
            'id' => $quiz->id,
            'question_text' => '<p>Kuis lama</p>',
        ]);

        $this->assertSame(0, \Illuminate\Support\Facades\Artisan::call('questions:clean-plain-text', [
            '--apply' => true,
        ]));
        $this->assertSame('Bank lama', $testQuestion->fresh()->question_text);
        $this->assertSame("Bahas\nbaris", $testQuestion->fresh()->explanation);
        $this->assertSame('A & B', $testQuestion->fresh()->options['A']);
        $this->assertSame('Kuis lama', $quiz->fresh()->question_text);
        $this->assertSame('Satu tebal', $quiz->fresh()->options['A']);
    }

    // FR-A11, AC-59, PS-30: CSV replacement validates final bounds before changing old quiz rows.
    public function test_unit_quiz_csv_replace_and_append_enforce_final_count_atomically(): void
    {
        $admin = $this->admin();
        $module = $this->module($admin);
        $unit = $this->unit($module);
        $old = collect(range(1, 4))->map(fn ($number) => $this->createQuiz($unit, "Kuis lama {$number}"));
        $replacement = collect(range(1, 3))->map(fn ($number) => $this->questionData([
            'question_text' => "Kuis baru {$number}",
        ]))->all();

        $this->actingAs($admin)
            ->post(route('admin.units.quizzes.bulk', $unit), [
                'source' => 'csv',
                'import_mode' => 'replace',
                'questions' => $replacement,
            ])
            ->assertRedirect(route('admin.units.quizzes.index', $unit))
            ->assertSessionHas('status', '3 soal berhasil mengganti kuis unit.');

        foreach ($old as $quiz) {
            $this->assertDatabaseMissing('unit_quizzes', ['id' => $quiz->id]);
        }
        $this->assertSame(['Kuis baru 1', 'Kuis baru 2', 'Kuis baru 3'], $unit->quizzes()->orderBy('id')->pluck('question_text')->all());

        $this->post(route('admin.units.quizzes.bulk', $unit), [
            'source' => 'csv',
            'import_mode' => 'append',
            'questions' => [
                $this->questionData(['question_text' => 'Tambahan satu']),
                $this->questionData(['question_text' => 'Tambahan dua']),
                $this->questionData(['question_text' => 'Tambahan tiga']),
            ],
        ])->assertSessionHasErrors(['questions']);
        $this->assertSame(3, $unit->quizzes()->count());

        $this->post(route('admin.units.quizzes.bulk', $unit), [
            'source' => 'csv',
            'import_mode' => 'replace',
            'questions' => [
                $this->questionData(['question_text' => 'Valid pengganti']),
                $this->questionData(['question_text' => 'Tidak valid', 'explanation' => '']),
                $this->questionData(['question_text' => 'Pengganti tiga']),
            ],
        ])->assertSessionHasErrors(['questions.1.explanation']);
        $this->assertSame(['Kuis baru 1', 'Kuis baru 2', 'Kuis baru 3'], $unit->quizzes()->orderBy('id')->pluck('question_text')->all());
    }

    // FR-A11, PS-30: bulk deletion is all-or-nothing and is allowed below the publication minimum.
    public function test_admin_can_bulk_delete_unit_quizzes_below_quality_gate_minimum(): void
    {
        $admin = $this->admin();
        $module = $this->module($admin);
        $unit = $this->unit($module);
        $quizzes = collect(range(1, 4))->map(fn ($number) => $this->createQuiz($unit, "Kuis {$number}"));
        $foreignUnit = $this->unit($this->module($this->admin()));
        $foreignQuiz = $this->createQuiz($foreignUnit, 'Kuis unit lain');

        $this->actingAs($admin)
            ->delete(route('admin.units.quizzes.bulk-destroy', $unit), [
                'question_ids' => [$quizzes[0]->id, $foreignQuiz->id],
            ])
            ->assertNotFound();
        $this->assertSame(4, $unit->quizzes()->count());

        $module->update(['status' => 'submitted']);
        $this->delete(route('admin.units.quizzes.bulk-destroy', $unit), [
            'question_ids' => $quizzes->pluck('id')->all(),
        ])->assertForbidden();
        $module->update(['status' => 'revision_required']);
        $this->delete(route('admin.units.quizzes.bulk-destroy', $unit), [
            'question_ids' => $quizzes->pluck('id')->all(),
        ])->assertSessionHas('status', '4 soal berhasil dihapus.');
        $this->assertSame(0, $unit->quizzes()->count());
        $checks = app(\App\Services\ModuleQualityGate::class)->inspect($module->fresh());
        $this->assertFalse($checks['PS-13']['passed']);
    }

    // FR-A05, FR-A11, FR-S05: Learner and Superadmin are forbidden from question routes.
    public function test_only_admin_can_access_test_bank_and_unit_quiz_routes(): void
    {
        $module = $this->module($this->admin());
        $unit = $this->unit($module);

        foreach ([Role::Learner, Role::Superadmin] as $role) {
            $user = User::factory()->create(['role' => $role->value]);
            $this->actingAs($user)
                ->get(route('admin.modules.questions.index', [$module, 'pre']))
                ->assertForbidden();
            $this->get(route('admin.units.quizzes.index', $unit))->assertForbidden();
        }
    }

    private function admin(): User
    {
        return User::factory()->create([
            'role' => Role::Admin->value,
            'is_temp_password' => false,
        ]);
    }

    private function module(User $creator, array $overrides = []): Module
    {
        return Module::query()->create(array_merge([
            'title' => 'Modul Soal',
            'description' => '',
            'status' => 'draft',
            'created_by' => $creator->id,
        ], $overrides));
    }

    private function unit(Module $module): Unit
    {
        return $module->units()->create([
            'title' => 'Unit Kuis',
            'learning_objective' => 'Memahami materi kuis.',
            'video_url' => 'https://example.test/video.mp4',
            'reading_content' => '',
            'sequence_order' => 1,
        ]);
    }

    private function questionData(array $overrides = []): array
    {
        return array_merge([
            'question_text' => 'Apa jawaban yang benar?',
            'options' => ['A' => 'Jawaban satu', 'B' => 'Jawaban dua', 'C' => 'Jawaban tiga'],
            'correct_key' => 'A',
            'explanation' => 'Pembahasan jawaban.',
        ], $overrides);
    }

    // AC-62: create a small valid PNG fixture without requiring the optional GD extension.
    private function pngFile(string $name = 'diagram.png', int $paddingBytes = 0): UploadedFile
    {
        $png = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADUlEQVR4nGP4z8AAAAMBAQDJ/pLvAAAAAElFTkSuQmCC',
            true,
        );

        if ($png === false) {
            throw new \RuntimeException('PNG fixture is invalid.');
        }

        return UploadedFile::fake()->createWithContent($name, $png.str_repeat("\0", $paddingBytes));
    }

    private function createTestQuestion(Module $module, string $type, string $text): TestQuestion
    {
        return $module->testQuestions()->create($this->questionData([
            'question_text' => $text,
            'type' => $type,
        ]));
    }

    private function createQuiz(Unit $unit, string $text): UnitQuiz
    {
        return $unit->quizzes()->create($this->questionData(['question_text' => $text]));
    }

    private function fillTestBanks(Module $module): void
    {
        $this->createTestQuestion($module, 'pre', 'Soal Pre-test');
        $this->createTestQuestion($module, 'post', 'Soal Post-test');
    }

    private function setQuestionSettings(Module $module): void
    {
        $this->actingAs($this->admin())
            ->put(route('admin.modules.questions.settings', $module), [
                'pre_question_count' => 1,
                'post_question_count' => 1,
                'shuffle_questions' => 0,
            ])
            ->assertRedirect();
    }
}
