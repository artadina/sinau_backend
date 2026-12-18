<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Certificate;
use App\Models\Module;
use App\Models\TestAttempt;
use App\Models\TestAttemptAnswer;
use App\Models\TestQuestion;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class LearnerCertificatesApiTest extends TestCase
{
    use RefreshDatabase;

    // FR-L36, AC-63: issuance is idempotent and certificate output contains no score.
    public function test_finishing_eligible_post_test_issues_one_module_certificate_and_retry_is_stable(): void
    {
        $learner = $this->learner();
        $module = $this->module();
        $unit = $this->unit($module);
        $this->completeUnit($learner, $unit);
        $attempt = $this->postAttempt($learner, $module);
        $token = $this->token($learner);

        $first = $this->withToken($token)
            ->postJson("/api/test-attempts/{$attempt->id}/finish")
            ->assertOk()
            ->assertJsonPath('data.certificates.module.module_title', $module->title)
            ->assertJsonPath('data.certificates.milestone', null)
            ->assertJsonMissingPath('data.certificates.module.score');

        $this->withToken($token)
            ->postJson("/api/test-attempts/{$attempt->id}/finish")
            ->assertOk()
            ->assertJsonPath(
                'data.certificates.module.certificate_number',
                $first->json('data.certificates.module.certificate_number'),
            );

        $this->assertDatabaseCount('certificates', 1);
        $this->assertDatabaseCount('user_badges', 1);
    }

    // FR-L36, AC-64: the configured milestone appears exactly at its module threshold.
    public function test_milestone_certificate_issues_once_when_threshold_is_reached(): void
    {
        config(['certificates.milestone_module_threshold' => 3]);
        $learner = $this->learner();
        $token = $this->token($learner);
        $thirdResponse = null;

        foreach (range(1, 4) as $number) {
            $module = $this->module("Modul sertifikat {$number}");
            $this->completeUnit($learner, $this->unit($module));
            $attempt = $this->postAttempt($learner, $module);
            $response = $this->withToken($token)
                ->postJson("/api/test-attempts/{$attempt->id}/finish")
                ->assertOk();

            if ($number === 2) {
                $response->assertJsonPath('data.certificates.milestone', null);
            } elseif ($number === 3) {
                $thirdResponse = $response;
                $response->assertJsonPath(
                    'data.certificates.milestone.module_title',
                    'Sertifikat Penyelesaian 3 Modul',
                );
            } elseif ($number === 4) {
                $response->assertJsonPath('data.certificates.milestone', null);
            }
        }

        $this->assertNotNull($thirdResponse);
        $this->assertDatabaseCount('certificates', 5);
        $this->assertSame(
            1,
            Certificate::query()->where('user_id', $learner->id)->where('type', 'milestone')->count(),
        );
    }

    // FR-L36, AC-63: private downloads survive archive and verification returns only approved fields.
    public function test_certificate_is_owner_only_snapshot_based_and_public_verification_is_minimal(): void
    {
        $learner = $this->learner();
        $otherLearner = $this->learner();
        $module = $this->module();
        $this->completeUnit($learner, $this->unit($module));
        $attempt = $this->postAttempt($learner, $module);
        $this->withToken($this->token($learner))
            ->postJson("/api/test-attempts/{$attempt->id}/finish")
            ->assertOk();
        $certificate = Certificate::query()->firstOrFail();
        $this->withToken($this->token($learner))->getJson('/api/certificates')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonMissingPath('data.0.verification_code')
            ->assertJsonMissingPath('data.0.score');
        $this->assertNotSame((int) $learner->id, (int) $otherLearner->id);
        $this->assertSame((int) $learner->id, (int) $certificate->user_id);

        Sanctum::actingAs($otherLearner);
        $this->getJson("/api/certificates/{$certificate->id}")
            ->assertNotFound();
        $this->get("/api/certificates/{$certificate->id}/pdf")->assertNotFound();

        Sanctum::actingAs($learner);
        $module->update(['status' => 'archived', 'title' => 'Judul modul berubah']);
        $pdf = $this->withToken($this->token($learner))
            ->get("/api/certificates/{$certificate->id}/pdf")
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());

        $verified = $this->postJson('/api/certificates/verify', [
            'certificate_number' => $certificate->certificate_number,
            'verification_code' => $certificate->verification_code,
        ])->assertOk();
        $verified->assertExactJson(['data' => [
            'learner_name' => $learner->name,
            'module_title' => $certificate->module_title,
            'issued_at' => $certificate->issued_at->toIso8601String(),
        ]]);
        $this->postJson('/api/certificates/verify', [
            'certificate_number' => $certificate->certificate_number,
            'verification_code' => 'kode-salah',
        ])->assertNotFound();
    }

    // FR-L36, AC-64: backfill processes completed eligible records repeatedly without duplicates.
    public function test_backfill_is_idempotent_for_preexisting_eligible_post_test_records(): void
    {
        $learner = $this->learner();
        $module = $this->module();
        $this->completeUnit($learner, $this->unit($module));
        $this->postAttempt($learner, $module, now()->subDay());

        $this->artisan('certificates:backfill')->assertExitCode(0);
        $this->artisan('certificates:backfill')->assertExitCode(0);

        $this->assertDatabaseCount('certificates', 1);
    }

    private function learner(): User
    {
        return User::factory()->create([
            'role' => Role::Learner->value,
            'consent_given' => true,
            'consent_at' => now(),
        ]);
    }

    private function token(User $user): string
    {
        return $user->createToken('certificate-test')->plainTextToken;
    }

    private function module(?string $title = null): Module
    {
        $admin = User::factory()->create(['role' => Role::Admin->value]);

        return Module::query()->create([
            'title' => $title ?? 'Modul sertifikat '.uniqid(),
            'description' => 'Deskripsi modul.',
            'learning_objectives' => 'Memahami materi.',
            'status' => 'published',
            'created_by' => $admin->id,
            'active_from' => today()->subDay(),
            'active_until' => today()->addDays(30),
        ]);
    }

    private function unit(Module $module): Unit
    {
        return Unit::query()->create([
            'module_id' => $module->id,
            'title' => 'Unit sertifikat',
            'learning_objective' => 'Memahami materi.',
            'video_url' => 'https://example.test/video.mp4',
            'reading_content' => '<p>Materi.</p>',
            'sequence_order' => 1,
            'duration' => 300,
            'is_active' => true,
        ]);
    }

    private function completeUnit(User $learner, Unit $unit): void
    {
        DB::table('learner_unit_progress')->insert([
            'user_id' => $learner->id,
            'unit_id' => $unit->id,
            'last_video_pos' => 300,
            'is_completed' => true,
            'updated_at' => now(),
        ]);
        DB::table('unit_quiz_attempts')->insert([
            'user_id' => $learner->id,
            'unit_id' => $unit->id,
            'score' => 50,
            'completed_at' => now(),
        ]);
    }

    private function postAttempt(User $learner, Module $module, $completedAt = null): TestAttempt
    {
        $question = TestQuestion::query()->create([
            'module_id' => $module->id,
            'type' => 'post',
            'question_format' => 'multiple_choice',
            'question_text' => 'Soal post-test sertifikat',
            'options' => ['A' => 'Benar', 'B' => 'Salah'],
            'correct_key' => 'A',
            'correct_keys' => ['A'],
            'explanation' => 'A adalah jawaban benar.',
        ]);
        $attempt = TestAttempt::query()->create([
            'user_id' => $learner->id,
            'module_id' => $module->id,
            'type' => 'post',
            'score' => 95,
            'completed_at' => $completedAt,
        ]);
        TestAttemptAnswer::query()->create([
            'attempt_id' => $attempt->id,
            'question_id' => $question->id,
            'selected_key' => 'A',
            'selected_keys' => ['A'],
            'is_correct' => true,
        ]);

        return $attempt;
    }
}
