<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Module;
use App\Models\TestAttempt;
use App\Models\Unit;
use App\Models\User;
use App\Models\UserBadge;
use App\Services\AdminResultsService;
use Database\Seeders\DemoHistorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LearnerHistoryApiTest extends TestCase
{
    use RefreshDatabase;

    // FR-L26, FR-L27, AC-17, AC-30: progress is private and uses active-unit aggregates.
    public function test_progress_returns_owner_data_and_admin_selected_scores_as_json_numbers(): void
    {
        $learner = $this->learner();
        $otherLearner = $this->learner();
        $module = $this->module();
        $firstUnit = $this->unit($module, 1);
        $secondUnit = $this->unit($module, 2);
        $inactiveUnit = $this->unit($module, 3, active: false);
        $pre = $this->attempt($learner, $module, 'pre', 50, now()->subDays(5));
        $this->attempt($learner, $module, 'post', 70, now()->subDays(3));
        $latestPost = $this->attempt($learner, $module, 'post', 83.25, now()->subDay());
        $this->attempt($learner, $module, 'post', 0, null);
        $otherAttempt = $this->attempt($otherLearner, $module, 'pre', 100, now());
        $this->recordProgress($learner, $firstUnit, true);
        $this->recordProgress($learner, $secondUnit, false);
        $this->recordProgress($learner, $inactiveUnit, true);
        DB::table('unit_quiz_attempts')->insert([
            'user_id' => $learner->id,
            'unit_id' => $firstUnit->id,
            'score' => 50,
            'completed_at' => now(),
        ]);

        $response = $this->withToken($this->token($learner))->getJson('/api/progress')->assertOk();
        $row = $response->json('data.0');
        $expectedPre = app(AdminResultsService::class)
            ->latestCompletedAttemptsQuery('pre', [
                'user_id' => $learner->id,
                'module_id' => $module->id,
            ])->first();
        $expectedPost = app(AdminResultsService::class)
            ->latestCompletedAttemptsQuery('post', [
                'user_id' => $learner->id,
                'module_id' => $module->id,
            ])->first();
        $adminRow = app(AdminResultsService::class)
            ->rows(['module_id' => $module->id], paginate: false)
            ->first(fn (array $adminResult): bool => $adminResult['learner'] === "{$learner->name} ({$learner->email})");

        $response->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.module.id', $module->id)
            ->assertJsonPath('data.0.progress_percent', 75)
            ->assertJsonPath('data.0.progress.completed_steps', 3)
            ->assertJsonPath('data.0.progress.total_steps', 4)
            ->assertJsonPath('data.0.units_completed', 1)
            ->assertJsonPath('data.0.units_total', 2)
            ->assertJsonPath('data.0.pre_test.status', 'completed')
            ->assertJsonPath('data.0.post_test.status', 'locked')
            ->assertJsonPath('data.0.post_test.units_remaining', 1)
            ->assertJsonPath('data.0.attempt_count', 3)
            ->assertJsonPath('data.0.badge', null);
        $this->assertSame((int) $pre->id, (int) $expectedPre->id);
        $this->assertSame((int) $latestPost->id, (int) $expectedPost->id);
        $this->assertSame((float) $expectedPre->score, (float) $row['pre_score']);
        $this->assertSame((float) $expectedPost->score, (float) $row['post_score']);
        $this->assertSame(33.25, $row['score_difference']);
        $this->assertSame((float) $adminRow['pre'], (float) $row['pre_score']);
        $this->assertSame((float) $adminRow['post'], (float) $row['post_score']);
        $this->assertSame((float) $adminRow['difference'], (float) $row['score_difference']);
        $this->assertContains(gettype($row['pre_score']), ['integer', 'double']);
        $this->assertContains(gettype($row['post_score']), ['integer', 'double']);
        $this->assertArrayNotHasKey('rank', $row);
        $this->assertArrayNotHasKey('ranking', $row);
    }

    // FR-L24, FR-L25, AC-28–AC-30: all completed attempts appear and comparison ties match Admin.
    public function test_history_includes_every_finished_attempt_and_marks_latest_comparison(): void
    {
        $learner = $this->learner();
        $otherLearner = $this->learner();
        $module = $this->module();
        $firstUnit = $this->unit($module, 1);
        $this->unit($module, 2);
        $inactiveUnit = $this->unit($module, 3, active: false);
        $pre = $this->attempt($learner, $module, 'pre', 60, now()->subDays(5));
        $olderPost = $this->attempt($learner, $module, 'post', 70, now()->subDays(2));
        $tieTime = now()->subDay();
        $tiedPost = $this->attempt($learner, $module, 'post', 75, $tieTime);
        $latestPost = $this->attempt($learner, $module, 'post', 85, $tieTime);
        $otherAttempt = $this->attempt($otherLearner, $module, 'post', 100, now());
        $this->recordProgress($learner, $firstUnit, false);
        $this->recordProgress($learner, $inactiveUnit, true);

        $response = $this->withToken($this->token($learner))
            ->getJson("/api/history/modules/{$module->id}")
            ->assertOk()
            ->assertJsonPath('data.module.id', $module->id)
            ->assertJsonPath('data.comparison.pre_score', 60)
            ->assertJsonPath('data.comparison.post_score', 85)
            ->assertJsonPath('data.comparison.score_difference', 25)
            ->assertJsonPath('data.comparison.pre_attempt_id', $pre->id)
            ->assertJsonPath('data.comparison.post_attempt_id', $latestPost->id)
            ->assertJsonPath('data.units.0.status', 'in_progress')
            ->assertJsonPath('data.units.1.status', 'not_started')
            ->assertJsonCount(2, 'data.units')
            ->assertJsonCount(4, 'data.attempts');

        $attempts = $response->json('data.attempts');
        $this->assertSame(
            ['id', 'type', 'score', 'completed_at', 'used_for_comparison'],
            array_keys($attempts[0]),
        );
        $this->assertSame(
            ['pre_score', 'post_score', 'score_difference', 'pre_attempt_id', 'post_attempt_id'],
            array_keys($response->json('data.comparison')),
        );
        $this->assertSame(
            [$latestPost->id, $tiedPost->id, $olderPost->id, $pre->id],
            array_column($attempts, 'id'),
        );
        $this->assertSame([true, false, false, true], array_column($attempts, 'used_for_comparison'));
        $this->assertContains(gettype($attempts[0]['score']), ['integer', 'double']);
        $this->assertMatchesRegularExpression('/(?:Z|[+-]\d{2}:\d{2})$/', $attempts[0]['completed_at']);
        $this->assertNotContains($otherAttempt->id, array_column($attempts, 'id'));
        $this->assertArrayNotHasKey('user_id', $response->json('data'));
    }

    // FR-L24–FR-L27, AC-30: empty history has null comparisons and empty personal collections.
    public function test_learner_without_history_receives_null_scores_and_empty_attempt_and_badge_lists(): void
    {
        $learner = $this->learner();
        $module = $this->module();
        $this->unit($module, 1);
        $token = $this->token($learner);

        $progress = $this->withToken($token)->getJson('/api/progress')->assertOk();
        $progress->assertJsonPath('data.0.pre_score', null)
            ->assertJsonPath('data.0.post_score', null)
            ->assertJsonPath('data.0.score_difference', null)
            ->assertJsonPath('data.0.attempt_count', 0)
            ->assertJsonPath('data.0.pre_test.status', 'not_started')
            ->assertJsonPath('data.0.post_test.status', 'locked');

        $history = $this->withToken($token)->getJson("/api/history/modules/{$module->id}")
            ->assertOk()
            ->assertJsonCount(0, 'data.attempts')
            ->assertJsonPath('data.comparison.pre_score', null)
            ->assertJsonPath('data.comparison.post_score', null)
            ->assertJsonPath('data.comparison.score_difference', null)
            ->assertJsonPath('data.comparison.pre_attempt_id', null)
            ->assertJsonPath('data.comparison.post_attempt_id', null)
            ->assertJsonPath('data.badge', null);
        $this->assertSame([], $history->json('data.attempts'));
        $this->withToken($token)->getJson('/api/badges')->assertOk()->assertExactJson(['data' => []]);
    }

    // FR-L17, FR-L18, FR-L22, AC-21, AC-27: expose all pre/post test states without leaking other records.
    public function test_progress_reports_in_progress_tests_and_post_test_unlock_states(): void
    {
        $learner = $this->learner();
        $lockedModule = $this->module();
        $lockedUnit = $this->unit($lockedModule, 1);
        $this->recordProgress($learner, $lockedUnit, false);
        $this->attempt($learner, $lockedModule, 'pre', 0, null);

        $runningPostModule = $this->module();
        $runningPostUnit = $this->unit($runningPostModule, 1);
        $this->recordProgress($learner, $runningPostUnit, true);
        DB::table('unit_quiz_attempts')->insert([
            'user_id' => $learner->id,
            'unit_id' => $runningPostUnit->id,
            'score' => 50,
            'completed_at' => now(),
        ]);
        $this->attempt($learner, $runningPostModule, 'pre', 65, now());
        $this->attempt($learner, $runningPostModule, 'post', 0, null);

        $readyModule = $this->module();
        $readyUnit = $this->unit($readyModule, 1);
        $this->recordProgress($learner, $readyUnit, true);
        DB::table('unit_quiz_attempts')->insert([
            'user_id' => $learner->id,
            'unit_id' => $readyUnit->id,
            'score' => 50,
            'completed_at' => now(),
        ]);

        $rows = $this->withToken($this->token($learner))->getJson('/api/progress')
            ->assertOk()
            ->json('data');
        $byModule = collect($rows)->keyBy('module.id');

        $this->assertSame('in_progress', $byModule[$lockedModule->id]['pre_test']['status']);
        $this->assertSame('locked', $byModule[$lockedModule->id]['post_test']['status']);
        $this->assertSame('in_progress', $byModule[$runningPostModule->id]['post_test']['status']);
        $this->assertSame(0, $byModule[$runningPostModule->id]['post_test']['units_remaining']);
        $this->assertSame('not_started', $byModule[$readyModule->id]['post_test']['status']);
    }

    // FR-L26, FR-L27: progress status ordering matches the module list and excludes drafts.
    public function test_progress_orders_module_status_by_latest_activity_and_completion_state(): void
    {
        $learner = $this->learner();
        $notStarted = $this->module();
        $olderProgress = $this->module();
        $olderUnit = $this->unit($olderProgress, 1);
        $newerPreTest = $this->module();
        $this->attempt($learner, $newerPreTest, 'pre', 0, null);

        $completed = $this->module();
        $completedUnit = $this->unit($completed, 1);
        $draft = $this->module('draft');
        $draftUnit = $this->unit($draft, 1);

        $this->recordProgress($learner, $olderUnit, false, now()->subDay());
        $this->recordProgress($learner, $completedUnit, true, now()->subDays(2));
        DB::table('unit_quiz_attempts')->insert([
            'user_id' => $learner->id,
            'unit_id' => $completedUnit->id,
            'score' => 50,
            'completed_at' => now(),
        ]);
        $this->attempt($learner, $completed, 'post', 80, now()->subDays(2));
        $this->recordProgress($learner, $draftUnit, true);
        $this->attempt($learner, $draft, 'post', 100, now());

        $rows = $this->withToken($this->token($learner))->getJson('/api/progress')
            ->assertOk()
            ->json('data');
        $moduleIds = array_map(fn (array $row): int => (int) $row['module']['id'], $rows);

        $this->assertSame(
            [$newerPreTest->id, $olderProgress->id, $notStarted->id, $completed->id],
            $moduleIds,
        );
        $this->assertSame(
            ['in_progress', 'in_progress', 'not_started', 'completed'],
            array_column($rows, 'status'),
        );
        $this->assertNotContains($draft->id, $moduleIds);
    }

    // FR-L24, FR-L25, AC-30: retain one available comparison score without inventing a difference.
    public function test_history_comparison_returns_null_for_a_missing_test_side(): void
    {
        $learner = $this->learner();
        $module = $this->module();
        $this->unit($module, 1);
        $post = $this->attempt($learner, $module, 'post', 72.5, now());

        $response = $this->withToken($this->token($learner))
            ->getJson("/api/history/modules/{$module->id}")
            ->assertOk()
            ->assertJsonPath('data.comparison.pre_score', null)
            ->assertJsonPath('data.comparison.post_score', 72.5)
            ->assertJsonPath('data.comparison.score_difference', null)
            ->assertJsonPath('data.comparison.pre_attempt_id', null)
            ->assertJsonPath('data.comparison.post_attempt_id', $post->id);

        $this->assertSame([true], array_column($response->json('data.attempts'), 'used_for_comparison'));
    }

    // FR-L26, FR-L27, AB-10, AC-30: only published progress and the owner's badges are exposed.
    public function test_progress_hides_draft_modules_and_badges_are_private(): void
    {
        $learner = $this->learner();
        $otherLearner = $this->learner();
        $published = $this->module();
        $draft = $this->module(status: 'draft');
        $this->unit($published, 1);
        $this->unit($draft, 1);
        UserBadge::query()->create([
            'user_id' => $learner->id,
            'module_id' => $published->id,
            'earned_at' => now(),
        ]);
        UserBadge::query()->create([
            'user_id' => $otherLearner->id,
            'module_id' => $draft->id,
            'earned_at' => now(),
        ]);
        $token = $this->token($learner);

        $this->withToken($token)->getJson('/api/progress')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.module.id', $published->id);
        $this->withToken($token)->getJson("/api/history/modules/{$draft->id}")
            ->assertNotFound()
            ->assertJsonPath('message', 'Data yang diminta tidak ditemukan atau belum dapat diakses.');

        $badges = $this->withToken($token)->getJson('/api/badges')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.module.id', $published->id);
        $badge = $badges->json('data.0');
        $this->assertEquals(['id', 'module', 'earned_at'], array_keys($badge));
        $this->assertArrayNotHasKey('user_id', $badge);
        $this->assertArrayNotHasKey('rank', $badge);
    }

    // AB-11, FR-S02: all history endpoints require learner consent.
    public function test_history_endpoints_reject_a_learner_without_consent(): void
    {
        $learner = $this->learner(consentGiven: false);
        $module = $this->module();
        $token = $this->token($learner);

        $this->getJson('/api/progress')->assertUnauthorized();
        $this->getJson("/api/history/modules/{$module->id}")->assertUnauthorized();
        $this->getJson('/api/badges')->assertUnauthorized();

        $this->withToken($token)->getJson('/api/progress')
            ->assertForbidden()
            ->assertJsonPath('code', 'consent_required');
        $this->withToken($token)->getJson("/api/history/modules/{$module->id}")
            ->assertForbidden()
            ->assertJsonPath('code', 'consent_required');
        $this->withToken($token)->getJson('/api/badges')
            ->assertForbidden()
            ->assertJsonPath('code', 'consent_required');

        $admin = User::factory()->create(['role' => Role::Admin->value]);
        $this->withToken($this->token($admin))->getJson('/api/progress')->assertForbidden();
        $this->withToken($this->token($admin))->getJson("/api/history/modules/{$module->id}")
            ->assertForbidden();
        $this->withToken($this->token($admin))->getJson('/api/badges')->assertForbidden();
    }

    // FR-L24, FR-L27, AC-28–AC-30: seed the three documented history demonstration states.
    public function test_demo_seeder_creates_badged_repeated_post_progress_only_and_empty_history_learners(): void
    {
        User::factory()->create(['role' => Role::Admin->value]);
        $this->seed(DemoHistorySeeder::class);
        $module = Module::query()->where('title', 'Dasar Pengelolaan Usaha')->firstOrFail();
        $withBadge = User::query()->where('email', 'riwayat2@sinau.test')->firstOrFail();
        $withoutPost = User::query()->where('email', 'riwayat3@sinau.test')->firstOrFail();
        $withoutHistory = User::query()->where('email', 'riwayat4@sinau.test')->firstOrFail();

        $this->assertSame(2, TestAttempt::query()
            ->where('user_id', $withBadge->id)
            ->where('module_id', $module->id)
            ->where('type', 'post')
            ->whereNotNull('completed_at')
            ->count());
        $this->assertSame(2, TestAttempt::query()
            ->where('user_id', $withBadge->id)
            ->where('module_id', $module->id)
            ->where('type', 'post')
            ->whereNotNull('completed_at')
            ->distinct('score')
            ->count('score'));
        $this->assertSame(1, UserBadge::query()
            ->where('user_id', $withBadge->id)
            ->where('module_id', $module->id)
            ->count());
        $this->assertSame(
            $module->units()->where('is_active', true)->count(),
            DB::table('learner_unit_progress')
                ->join('units', 'units.id', '=', 'learner_unit_progress.unit_id')
                ->where('learner_unit_progress.user_id', $withBadge->id)
                ->where('learner_unit_progress.is_completed', true)
                ->where('units.is_active', true)
                ->count(),
        );
        $this->assertSame(1, TestAttempt::query()
            ->where('user_id', $withoutPost->id)
            ->where('module_id', $module->id)
            ->where('type', 'pre')
            ->whereNotNull('completed_at')
            ->count());
        $this->assertSame(0, TestAttempt::query()
            ->where('user_id', $withoutPost->id)
            ->where('module_id', $module->id)
            ->where('type', 'post')
            ->count());
        $completedUnits = DB::table('learner_unit_progress')
            ->join('units', 'units.id', '=', 'learner_unit_progress.unit_id')
            ->where('learner_unit_progress.user_id', $withoutPost->id)
            ->where('units.module_id', $module->id)
            ->where('units.is_active', true)
            ->where('learner_unit_progress.is_completed', true)
            ->count();
        $this->assertLessThan($module->units()->where('is_active', true)->count(), $completedUnits);
        $this->assertSame(0, TestAttempt::query()->where('user_id', $withoutHistory->id)->count());
        $this->assertSame(0, DB::table('learner_unit_progress')
            ->where('user_id', $withoutHistory->id)->count());
        $this->assertSame(0, UserBadge::query()->where('user_id', $withoutHistory->id)->count());
    }

    private function learner(bool $consentGiven = true): User
    {
        return User::factory()->create([
            'role' => Role::Learner->value,
            'consent_given' => $consentGiven,
            'consent_at' => $consentGiven ? now() : null,
        ]);
    }

    private function token(User $user): string
    {
        return $user->createToken('learner-history-test')->plainTextToken;
    }

    private function module(string $status = 'published'): Module
    {
        $admin = User::factory()->create(['role' => Role::Admin->value]);

        return Module::query()->create([
            'title' => 'Modul Riwayat '.uniqid(),
            'description' => 'Modul untuk pengujian riwayat.',
            'learning_objectives' => 'Memahami progres dan riwayat.',
            'status' => $status,
            'created_by' => $admin->id,
            'active_from' => today()->subDay(),
            'active_until' => today()->addDays(30),
        ]);
    }

    private function unit(Module $module, int $sequence, bool $active = true): Unit
    {
        return Unit::query()->create([
            'module_id' => $module->id,
            'title' => "Unit {$sequence}",
            'learning_objective' => 'Memahami tujuan unit.',
            'video_url' => 'https://example.test/video.mp4',
            'reading_content' => '<p>Materi unit.</p>',
            'sequence_order' => $sequence,
            'duration' => 300,
            'is_active' => $active,
        ]);
    }

    private function attempt(
        User $learner,
        Module $module,
        string $type,
        float $score,
        ?Carbon $completedAt,
    ): TestAttempt {
        return TestAttempt::query()->create([
            'user_id' => $learner->id,
            'module_id' => $module->id,
            'type' => $type,
            'score' => $score,
            'completed_at' => $completedAt,
        ]);
    }

    private function recordProgress(User $learner, Unit $unit, bool $completed, ?Carbon $updatedAt = null): void
    {
        DB::table('learner_unit_progress')->insert([
            'user_id' => $learner->id,
            'unit_id' => $unit->id,
            'last_video_pos' => $completed ? 300 : 60,
            'is_completed' => $completed,
            'updated_at' => $updatedAt ?? now(),
        ]);
    }
}
