<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\ForumPost;
use App\Models\Module;
use App\Models\TestAttempt;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\DemoHistorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LearnerMaterialApiTest extends TestCase
{
    use RefreshDatabase;

    // FR-L08, AB-08, AC-14: list only active published modules with active-unit aggregates.
    public function test_module_list_excludes_unavailable_modules_and_uses_only_active_units(): void
    {
        $learner = $this->learner();
        $published = $this->module();
        $first = $this->unit($published, 1, duration: 300);
        $this->unit($published, 2, duration: null);
        $this->unit($published, 3, active: false, duration: 500);
        $this->module(status: 'draft');
        $this->module(activeFrom: today()->subDays(10), activeUntil: today()->subDay());

        DB::table('learner_unit_progress')->insert([
            'user_id' => $learner->id,
            'unit_id' => $first->id,
            'last_video_pos' => 60,
            'is_completed' => true,
            'updated_at' => now(),
        ]);
        DB::table('unit_quiz_attempts')->insert([
            'user_id' => $learner->id,
            'unit_id' => $first->id,
            'score' => 50,
            'completed_at' => now(),
        ]);

        $this->withToken($this->token($learner))->getJson('/api/modules')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $published->id)
            ->assertJsonPath('data.0.active_unit_count', 2)
            ->assertJsonPath('data.0.estimated_duration', 300)
            ->assertJsonPath('data.0.progress_percentage', 25)
            ->assertJsonPath('data.0.progress.completed_steps', 1)
            ->assertJsonPath('data.0.progress.total_steps', 4)
            ->assertJsonPath('data.0.progress.position_label', 'Menunggu pre-test');
    }

    // FR-L42, AC-76: expose only the creator display name and label soft-deleted Admins.
    public function test_module_lists_and_detail_return_creator_display_name(): void
    {
        $learner = $this->learner();
        $module = $this->module();
        $creator = $module->creator;
        $creator->update(['name' => 'Ayu Pratama']);

        $this->withToken($this->token($learner))->getJson('/api/modules')
            ->assertOk()
            ->assertJsonPath('data.0.creator_name', 'Ayu Pratama')
            ->assertJsonMissingPath('data.0.creator.email');

        $this->withToken($this->token($learner))->getJson('/api/modules/trending')
            ->assertOk()
            ->assertJsonPath('data.0.creator_name', 'Ayu Pratama');

        $this->withToken($this->token($learner))->getJson("/api/modules/{$module->id}")
            ->assertOk()
            ->assertJsonPath('data.creator_name', 'Ayu Pratama')
            ->assertJsonMissingPath('data.creator.email');

        $creator->delete();

        $this->withToken($this->token($learner))->getJson('/api/modules')
            ->assertOk()
            ->assertJsonPath('data.0.creator_name', 'Ayu Pratama (akun dihapus)');

        $this->withToken($this->token($learner))->getJson("/api/modules/{$module->id}")
            ->assertOk()
            ->assertJsonPath('data.creator_name', 'Ayu Pratama (akun dihapus)');
    }

    // FR-L08, FR-L26, FR-L27: list module status in activity order and keep drafts hidden.
    public function test_module_list_returns_statuses_and_orders_by_recent_activity_then_state(): void
    {
        $learner = $this->learner();
        $notStarted = $this->module();
        $olderProgress = $this->module();
        $olderUnit = $this->unit($olderProgress, 1);
        $newerPreTest = $this->module();
        $this->completePreTest($learner, $newerPreTest);

        $completed = $this->module();
        $completedUnit = $this->unit($completed, 1);
        DB::table('learner_unit_progress')->insert([
            'user_id' => $learner->id,
            'unit_id' => $olderUnit->id,
            'last_video_pos' => 60,
            'is_completed' => false,
            'updated_at' => now()->subDay(),
        ]);
        DB::table('learner_unit_progress')->insert([
            'user_id' => $learner->id,
            'unit_id' => $completedUnit->id,
            'last_video_pos' => 300,
            'is_completed' => true,
            'updated_at' => now()->subDays(2),
        ]);
        DB::table('unit_quiz_attempts')->insert([
            'user_id' => $learner->id,
            'unit_id' => $completedUnit->id,
            'score' => 50,
            'completed_at' => now(),
        ]);
        $this->completePreTest($learner, $completed, 'post');

        $draft = $this->module(status: 'draft');
        $draftUnit = $this->unit($draft, 1);
        DB::table('learner_unit_progress')->insert([
            'user_id' => $learner->id,
            'unit_id' => $draftUnit->id,
            'last_video_pos' => 300,
            'is_completed' => true,
            'updated_at' => now(),
        ]);
        $this->completePreTest($learner, $draft, 'post');

        $modules = $this->withToken($this->token($learner))->getJson('/api/modules')
            ->assertOk()
            ->json('data');

        $this->assertSame(
            [$newerPreTest->id, $olderProgress->id, $notStarted->id, $completed->id],
            array_column($modules, 'id'),
        );
        $this->assertSame(
            ['in_progress', 'in_progress', 'not_started', 'completed'],
            array_column($modules, 'status'),
        );
        $this->assertNotContains($draft->id, array_column($modules, 'id'));
    }

    // FR-L41, AB-19, AC-75: count unique pre-test starters and rank active modules without exposing identities.
    public function test_module_popularity_counts_unique_learners_and_trending_is_stably_ranked(): void
    {
        $viewer = $this->learner();
        $firstLearner = $this->learner();
        $secondLearner = $this->learner();
        $thirdLearner = $this->learner();
        $deletedLearner = $this->learner();
        $admin = User::factory()->create(['role' => Role::Admin->value]);
        $mostPopular = $this->module();
        $tieByIdFirst = $this->module();
        $tieByIdSecond = $this->module();
        $draft = $this->module(status: 'draft');

        $createAttempt = function (User $user, Module $module, string $type, mixed $completedAt = null): void {
            TestAttempt::query()->create([
                'user_id' => $user->id,
                'module_id' => $module->id,
                'type' => $type,
                'score' => 0,
                'completed_at' => $completedAt,
            ]);
        };

        $createAttempt($firstLearner, $mostPopular, 'pre', now()->subYears(2));
        $createAttempt($firstLearner, $mostPopular, 'pre');
        $createAttempt($secondLearner, $mostPopular, 'pre', now()->subYear());
        $createAttempt($secondLearner, $mostPopular, 'post', now());
        $createAttempt($deletedLearner, $mostPopular, 'pre');
        $deletedLearner->delete();
        $createAttempt($admin, $mostPopular, 'pre');
        $createAttempt($firstLearner, $draft, 'pre');
        $createAttempt($thirdLearner, $tieByIdFirst, 'pre');
        $createAttempt($viewer, $tieByIdSecond, 'pre');

        $trending = $this->withToken($this->token($viewer))
            ->getJson('/api/modules/trending')
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.id', $mostPopular->id)
            ->assertJsonPath('data.0.learner_count', 2)
            ->assertJsonPath('data.0.popularity_rank', 1)
            ->assertJsonPath('data.1.id', $tieByIdFirst->id)
            ->assertJsonPath('data.1.learner_count', 1)
            ->assertJsonPath('data.1.popularity_rank', 2)
            ->assertJsonPath('data.2.id', $tieByIdSecond->id)
            ->assertJsonPath('data.2.popularity_rank', 3)
            ->json('data');
        $this->assertArrayNotHasKey('user_id', $trending[0]);

        $modules = $this->withToken($this->token($viewer))->getJson('/api/modules')
            ->assertOk()
            ->json('data');
        $mostPopularSummary = collect($modules)->firstWhere('id', $mostPopular->id);
        $this->assertSame(1, $mostPopularSummary['popularity_rank']);
        $this->assertSame(2, $mostPopularSummary['learner_count']);
        $this->withToken($this->token($viewer))->getJson("/api/modules/{$mostPopular->id}")
            ->assertOk()
            ->assertJsonPath('data.learner_count', 2);
    }

    // FR-L08, AC-14: cover paths stay relative so mobile resolves them against its API host.
    public function test_module_cover_is_returned_as_a_host_independent_storage_path(): void
    {
        Storage::fake('public');
        $learner = $this->learner();
        $module = $this->module();
        $module->update(['cover_image' => 'modules/covers/supply-chain.jpg']);
        Storage::disk('public')->put($module->cover_image, 'cover image');

        $this->withToken($this->token($learner))->getJson('/api/modules')
            ->assertOk()
            ->assertJsonPath('data.0.cover', '/storage/modules/covers/supply-chain.jpg')
            ->assertJsonMissing([
                'cover' => 'http://localhost/storage/modules/covers/supply-chain.jpg',
            ]);

        Storage::disk('public')->assertExists($module->cover_image);
    }

    // AB-11, FR-S02: all material endpoints require consent and a Learner token.
    public function test_material_api_requires_consent_and_rejects_non_learner_tokens(): void
    {
        $learnerWithoutConsent = $this->learner(consentGiven: false);
        $this->withToken($this->token($learnerWithoutConsent))->getJson('/api/modules')
            ->assertForbidden()
            ->assertJsonPath('code', 'consent_required')
            ->assertJsonPath('message', 'Anda perlu menyetujui penggunaan data sebelum mulai belajar.');

        $admin = User::factory()->create(['role' => Role::Admin->value]);
        $this->withToken($this->token($admin))->getJson('/api/modules')->assertForbidden();
    }

    // FR-L10, FR-S03, AC-15, FR-S07: save and retrieve progress without exposing a YouTube URL.
    public function test_video_id_is_safe_and_saved_position_is_returned_for_the_owner(): void
    {
        $learner = $this->learner();
        $module = $this->module();
        $unit = $this->unit($module, 1, videoUrl: 'https://www.youtube.com/watch?v=dQw4w9WgXcQ');
        $image = '123e4567-e89b-12d3-a456-426614174000.png';
        $unit->update([
            'reading_content' => "<p><img src=\"/admin/units/{$unit->id}/material/images/{$image}\" alt=\"Gambar\"></p>",
        ]);
        $this->completePreTest($learner, $module);
        $token = $this->token($learner);

        $this->withToken($token)->putJson("/api/units/{$unit->id}/progress", [
            'last_video_pos' => 75,
        ])->assertOk()
            ->assertJsonPath('data.last_video_pos', 75)
            ->assertJsonPath('data.is_completed', false);

        $this->withToken($token)->getJson("/api/units/{$unit->id}")
            ->assertOk()
            ->assertJsonPath('data.video.type', 'youtube')
            ->assertJsonPath('data.video.video_id', 'dQw4w9WgXcQ')
            ->assertJsonMissingPath('data.video.url')
            ->assertJsonPath('data.last_video_pos', 75)
            ->assertJsonPath('data.is_completed', false)
            ->assertJsonPath(
                'data.reading_content',
                "<p><img src=\"/api/units/{$unit->id}/material/images/{$image}\" alt=\"Gambar\" /></p>",
            )
            ->assertDontSee('youtube.com/watch');
    }

    // FR-L09, AB-03, AC-14: hide drafts and report per-user unit and test states.
    public function test_module_detail_hides_drafts_and_returns_owner_specific_statuses(): void
    {
        $learner = $this->learner();
        $draft = $this->module(status: 'draft');
        $this->unit($draft, 1);
        $this->withToken($this->token($learner))->getJson("/api/modules/{$draft->id}")
            ->assertNotFound()
            ->assertJsonPath('message', 'Data yang diminta tidak ditemukan atau belum dapat diakses.');

        $module = $this->module();
        $completed = $this->unit($module, 1);
        $inProgress = $this->unit($module, 2);
        $notStarted = $this->unit($module, 3);
        $this->completePreTest($learner, $module);
        DB::table('learner_unit_progress')->insert([
            [
                'user_id' => $learner->id,
                'unit_id' => $completed->id,
                'last_video_pos' => 30,
                'is_completed' => true,
                'updated_at' => now(),
            ],
            [
                'user_id' => $learner->id,
                'unit_id' => $inProgress->id,
                'last_video_pos' => 30,
                'is_completed' => false,
                'updated_at' => now(),
            ],
        ]);
        DB::table('unit_quiz_attempts')->insert([
            'user_id' => $learner->id,
            'unit_id' => $completed->id,
            'score' => 50,
            'completed_at' => now(),
        ]);
        $this->completePreTest($learner, $module, 'post');

        $this->withToken($this->token($learner))->getJson("/api/modules/{$module->id}")
            ->assertOk()
            ->assertJsonPath('data.progress_percentage', 60)
            ->assertJsonPath('data.progress.completed_steps', 3)
            ->assertJsonPath('data.progress.total_steps', 5)
            ->assertJsonPath('data.progress.position_label', 'Unit 2 dari 3')
            ->assertJsonPath('data.progress.steps.0.status', 'selesai')
            ->assertJsonPath('data.progress.steps.1.status', 'selesai')
            ->assertJsonPath('data.progress.steps.4.status', 'selesai')
            ->assertJsonPath('data.pre_test.status', 'selesai')
            ->assertJsonPath('data.post_test.status', 'terkunci')
            ->assertJsonPath('data.units.0.status', 'selesai')
            ->assertJsonPath('data.units.1.status', 'sedang')
            ->assertJsonPath('data.units.2.status', 'belum');

        DB::table('learner_unit_progress')
            ->where('user_id', $learner->id)
            ->where('unit_id', $inProgress->id)
            ->update(['is_completed' => true, 'updated_at' => now()]);
        DB::table('learner_unit_progress')->insert([
            'user_id' => $learner->id,
            'unit_id' => $notStarted->id,
            'last_video_pos' => 0,
            'is_completed' => true,
            'updated_at' => now(),
        ]);
        DB::table('unit_quiz_attempts')->insert([
            [
                'user_id' => $learner->id,
                'unit_id' => $inProgress->id,
                'score' => 50,
                'completed_at' => now(),
            ],
            [
                'user_id' => $learner->id,
                'unit_id' => $notStarted->id,
                'score' => 50,
                'completed_at' => now(),
            ],
        ]);
        $this->withToken($this->token($learner))->getJson("/api/modules/{$module->id}")
            ->assertOk()
            ->assertJsonPath('data.progress_percentage', 100)
            ->assertJsonPath('data.post_test.status', 'selesai');

        $this->assertNotSame($notStarted->id, $inProgress->id);
    }

    // FR-L10, AC-16: file videos are returned as file URLs, unlike YouTube IDs.
    public function test_direct_video_is_returned_as_a_file_url(): void
    {
        $learner = $this->learner();
        $module = $this->module();
        $unit = $this->unit($module, 1, videoUrl: 'https://cdn.example.test/video.mp4');
        $this->completePreTest($learner, $module);

        $this->withToken($this->token($learner))->getJson("/api/units/{$unit->id}")
            ->assertOk()
            ->assertJsonPath('data.video.type', 'file')
            ->assertJsonPath('data.video.url', 'https://cdn.example.test/video.mp4');
    }

    // EC-03, AC-19: draft, inactive, and pre-test-locked units are rejected with clear codes.
    public function test_unit_access_rejects_draft_inactive_and_pretest_locked_units(): void
    {
        $learner = $this->learner();
        $draft = $this->module(status: 'draft');
        $draftUnit = $this->unit($draft, 1);
        $published = $this->module();
        $inactive = $this->unit($published, 1, active: false);
        $locked = $this->unit($published, 2);

        $this->withToken($this->token($learner))->getJson("/api/units/{$draftUnit->id}")
            ->assertForbidden()
            ->assertJsonPath('code', 'module_unavailable');
        $this->withToken($this->token($learner))->getJson("/api/units/{$locked->id}")
            ->assertForbidden()
            ->assertJsonPath('code', 'pretest_required')
            ->assertJsonPath('message', 'Selesaikan pre-test modul terlebih dahulu untuk membuka materi.');

        $this->completePreTest($learner, $published);
        $this->withToken($this->token($learner))->getJson("/api/units/{$inactive->id}")
            ->assertForbidden()
            ->assertJsonPath('code', 'unit_inactive');
    }

    // FR-L40, AB-18, AC-74: expose module lock state while blocking module-specific activity APIs.
    public function test_active_module_lock_blocks_other_module_activity_but_keeps_status_visible(): void
    {
        $learner = $this->learner();
        $activeModule = $this->module();
        $otherModule = $this->module();
        $otherUnit = $this->unit($otherModule, 1);
        TestAttempt::query()->create([
            'user_id' => $learner->id,
            'module_id' => $activeModule->id,
            'type' => 'pre',
            'score' => 0,
            'completed_at' => null,
        ]);
        $otherAttempt = TestAttempt::query()->create([
            'user_id' => $learner->id,
            'module_id' => $otherModule->id,
            'type' => 'pre',
            'score' => 0,
            'completed_at' => null,
        ]);
        $otherPost = ForumPost::query()->create([
            'module_id' => $otherModule->id,
            'unit_id' => null,
            'user_id' => $learner->id,
            'parent_id' => null,
            'content' => 'Topik modul lain.',
        ]);
        $token = $this->token($learner);

        $modules = $this->withToken($token)->getJson('/api/modules')->assertOk()->json('data');
        $otherSummary = collect($modules)->firstWhere('id', $otherModule->id);
        $this->assertTrue($otherSummary['locked']);

        $this->withToken($token)->getJson("/api/modules/{$otherModule->id}")
            ->assertOk()
            ->assertJsonPath('data.locked', true)
            ->assertJsonPath('data.units.0.can_download', false);
        $progress = $this->withToken($token)->getJson('/api/progress')
            ->assertOk()
            ->json('data');
        $otherProgress = collect($progress)->firstWhere('module.id', $otherModule->id);
        $this->assertTrue($otherProgress['locked']);

        $this->withToken($token)->getJson("/api/units/{$otherUnit->id}")
            ->assertForbidden()
            ->assertJsonPath('code', 'module_locked');
        $this->withToken($token)->putJson("/api/units/{$otherUnit->id}/progress", [
            'last_video_pos' => 30,
        ])->assertForbidden()
            ->assertJsonPath('code', 'module_locked');
        $this->withToken($token)->postJson("/api/units/{$otherUnit->id}/complete")
            ->assertForbidden()
            ->assertJsonPath('code', 'module_locked');
        $this->withToken($token)->getJson("/api/units/{$otherUnit->id}/quiz")
            ->assertForbidden()
            ->assertJsonPath('code', 'module_locked');
        $this->withToken($token)->postJson("/api/units/{$otherUnit->id}/quiz/submit", [
            'answers' => [],
        ])->assertForbidden()
            ->assertJsonPath('code', 'module_locked');
        $this->withToken($token)->getJson("/api/units/{$otherUnit->id}/reading.pdf")
            ->assertForbidden()
            ->assertJsonPath('code', 'module_locked');
        $this->withToken($token)->getJson("/api/modules/{$otherModule->id}/reading.pdf")
            ->assertForbidden()
            ->assertJsonPath('code', 'module_locked');
        $this->withToken($token)->getJson("/api/modules/{$otherModule->id}/forum")
            ->assertForbidden()
            ->assertJsonPath('code', 'module_locked');
        $this->withToken($token)->getJson("/api/units/{$otherUnit->id}/material/images/example.png")
            ->assertForbidden()
            ->assertJsonPath('code', 'module_locked');
        $this->withToken($token)->putJson("/api/test-attempts/{$otherAttempt->id}/answers", [
            'answers' => [],
        ])->assertForbidden()
            ->assertJsonPath('code', 'module_locked');
        $this->withToken($token)->postJson("/api/test-attempts/{$otherAttempt->id}/finish")
            ->assertForbidden()
            ->assertJsonPath('code', 'module_locked');
        $this->withToken($token)->getJson("/api/forum/posts/{$otherPost->id}")
            ->assertForbidden()
            ->assertJsonPath('code', 'module_locked');
    }

    // FR-L13, FR-L29, FR-L30, AC-17, AC-25, AC-26: unit completion requires the latest quiz attempt to pass.
    public function test_unit_completion_and_next_unit_require_passing_quiz(): void
    {
        $learner = $this->learner();
        $module = $this->module();
        $first = $this->unit($module, 1, duration: 300);
        $second = $this->unit($module, 2, duration: 300);
        $this->completePreTest($learner, $module);
        $token = $this->token($learner);

        $this->withToken($token)->postJson("/api/units/{$first->id}/complete")
            ->assertForbidden()
            ->assertJsonPath('code', 'unit_quiz_not_passed');
        $this->assertDatabaseMissing('learner_unit_progress', [
            'user_id' => $learner->id,
            'unit_id' => $first->id,
        ]);

        DB::table('unit_quiz_attempts')->insert([
            'user_id' => $learner->id,
            'unit_id' => $first->id,
            'score' => 49,
            'completed_at' => now(),
        ]);
        $this->withToken($token)->postJson("/api/units/{$first->id}/complete")
            ->assertForbidden()
            ->assertJsonPath('code', 'unit_quiz_not_passed');
        $this->withToken($token)->getJson("/api/units/{$second->id}")
            ->assertForbidden()
            ->assertJsonPath('code', 'previous_unit_quiz_not_passed');

        DB::table('unit_quiz_attempts')->insert([
            'user_id' => $learner->id,
            'unit_id' => $first->id,
            'score' => 50,
            'completed_at' => now(),
        ]);
        $this->withToken($token)->postJson("/api/units/{$first->id}/complete")
            ->assertOk()
            ->assertJsonPath('data.is_completed', true)
            ->assertJsonPath('data.next_unit.id', $second->id);
        $this->withToken($token)->getJson("/api/units/{$second->id}")
            ->assertOk();
    }

    // FR-L13, FR-L14, AC-17, AC-18: completion is idempotent and home resumes the latest unit.
    public function test_completion_updates_progress_home_and_allows_reopening_completed_unit(): void
    {
        $learner = $this->learner();
        $module = $this->module();
        $first = $this->unit($module, 1, duration: 300);
        $second = $this->unit($module, 2, duration: 300);
        $this->completePreTest($learner, $module);
        $token = $this->token($learner);
        DB::table('unit_quiz_attempts')->insert([
            [
                'user_id' => $learner->id,
                'unit_id' => $first->id,
                'score' => 50,
                'completed_at' => now(),
            ],
            [
                'user_id' => $learner->id,
                'unit_id' => $second->id,
                'score' => 50,
                'completed_at' => now(),
            ],
        ]);

        $this->withToken($token)->postJson("/api/units/{$first->id}/complete")
            ->assertOk()
            ->assertJsonPath('data.is_completed', true)
            ->assertJsonPath('data.module_progress_percentage', 50)
            ->assertJsonPath('data.next_unit.id', $second->id);

        $this->withToken($token)->getJson("/api/units/{$first->id}")
            ->assertOk()
            ->assertJsonPath('data.is_completed', true);

        $this->withToken($token)->putJson("/api/units/{$first->id}/progress", [
            'last_video_pos' => 75,
        ])->assertOk()
            ->assertJsonPath('data.last_video_pos', 75)
            ->assertJsonPath('data.is_completed', true);
        $this->withToken($token)->getJson('/api/home')
            ->assertOk()
            ->assertJsonPath('data.continue_learning.unit_id', $first->id)
            ->assertJsonPath('data.continue_learning.remaining_duration', 225);

        $this->withToken($token)->postJson("/api/units/{$second->id}/complete")
            ->assertOk()
            ->assertJsonPath('data.module_progress_percentage', 75)
            ->assertJsonPath('data.next_unit', null);
        $this->withToken($token)->postJson("/api/units/{$second->id}/complete")
            ->assertOk()
            ->assertJsonPath('data.is_completed', true);

        $this->assertDatabaseCount('learner_unit_progress', 2);
        $this->withToken($token)->getJson('/api/home')
            ->assertOk()
            ->assertJsonPath('data.continue_learning.unit_id', $second->id);
    }

    // FR-L37, AC-65: calculate the complete test/unit sequence and recalculate after unit changes.
    public function test_step_progress_is_stable_through_quiz_rollback_and_recalculates_when_units_change(): void
    {
        $learner = $this->learner();
        $module = $this->module();
        $first = $this->unit($module, 1);
        $second = $this->unit($module, 2);
        $this->completePreTest($learner, $module);
        DB::table('learner_unit_progress')->insert([
            'user_id' => $learner->id,
            'unit_id' => $first->id,
            'last_video_pos' => 300,
            'is_completed' => true,
            'updated_at' => now(),
        ]);
        $token = $this->token($learner);

        $this->withToken($token)->getJson('/api/modules')
            ->assertOk()
            ->assertJsonPath('data.0.progress_percentage', 25)
            ->assertJsonPath('data.0.progress.position_label', 'Unit 1 dari 2');

        DB::table('unit_quiz_attempts')->insert([
            'user_id' => $learner->id,
            'unit_id' => $first->id,
            'score' => 50,
            'completed_at' => now(),
        ]);
        $this->withToken($token)->getJson("/api/modules/{$module->id}")
            ->assertOk()
            ->assertJsonPath('data.progress_percentage', 50)
            ->assertJsonPath('data.progress.position_label', 'Unit 2 dari 2');

        DB::table('learner_unit_progress')->insert([
            'user_id' => $learner->id,
            'unit_id' => $second->id,
            'last_video_pos' => 300,
            'is_completed' => true,
            'updated_at' => now(),
        ]);
        DB::table('unit_quiz_attempts')->insert([
            'user_id' => $learner->id,
            'unit_id' => $second->id,
            'score' => 50,
            'completed_at' => now(),
        ]);
        $this->withToken($token)->getJson("/api/modules/{$module->id}")
            ->assertOk()
            ->assertJsonPath('data.progress_percentage', 75)
            ->assertJsonPath('data.progress.position_label', 'Menunggu post-test');

        $this->completePreTest($learner, $module, 'post');
        $this->withToken($token)->getJson("/api/modules/{$module->id}")
            ->assertOk()
            ->assertJsonPath('data.progress_percentage', 100)
            ->assertJsonPath('data.progress.position_label', 'Selesai');

        $third = $this->unit($module, 3);
        $this->withToken($token)->getJson('/api/modules')
            ->assertOk()
            ->assertJsonPath('data.0.progress_percentage', 80)
            ->assertJsonPath('data.0.progress.total_steps', 5)
            ->assertJsonPath('data.0.progress.position_label', 'Unit 3 dari 3');
        $this->assertNotSame($first->id, $third->id);
    }

    // AB-09, FR-S03: progress and continuation never leak from another Learner.
    public function test_learner_cannot_read_another_learners_progress(): void
    {
        $learnerA = $this->learner();
        $learnerB = $this->learner();
        $module = $this->module();
        $unit = $this->unit($module, 1);
        $this->completePreTest($learnerA, $module);
        $this->completePreTest($learnerB, $module);
        DB::table('learner_unit_progress')->insert([
            'user_id' => $learnerB->id,
            'unit_id' => $unit->id,
            'last_video_pos' => 120,
            'is_completed' => true,
            'updated_at' => now(),
        ]);

        $this->withToken($this->token($learnerA))->getJson("/api/units/{$unit->id}")
            ->assertOk()
            ->assertJsonPath('data.last_video_pos', null)
            ->assertJsonPath('data.is_completed', false);
        $this->withToken($this->token($learnerA))->getJson("/api/modules/{$module->id}")
            ->assertOk()
            ->assertJsonPath('data.progress_percentage', 33)
            ->assertJsonPath('data.units.0.status', 'belum');
        $this->withToken($this->token($learnerA))->getJson('/api/home')
            ->assertOk()
            ->assertJsonPath('data.continue_learning', null);
    }

    // FR-L14, AC-17: home ignores newer progress for drafts and inactive units.
    public function test_home_ignores_draft_modules_and_inactive_units(): void
    {
        $learner = $this->learner();
        $published = $this->module();
        $visibleUnit = $this->unit($published, 1, duration: null);
        $inactiveUnit = $this->unit($published, 2, active: false);
        $draft = $this->module(status: 'draft');
        $draftUnit = $this->unit($draft, 1);
        DB::table('learner_unit_progress')->insert([
            [
                'user_id' => $learner->id,
                'unit_id' => $visibleUnit->id,
                'last_video_pos' => 15,
                'is_completed' => false,
                'updated_at' => now(),
            ],
            [
                'user_id' => $learner->id,
                'unit_id' => $inactiveUnit->id,
                'last_video_pos' => 30,
                'is_completed' => false,
                'updated_at' => now()->addSecond(),
            ],
            [
                'user_id' => $learner->id,
                'unit_id' => $draftUnit->id,
                'last_video_pos' => 45,
                'is_completed' => false,
                'updated_at' => now()->addSeconds(2),
            ],
        ]);

        $this->withToken($this->token($learner))->getJson('/api/home')
            ->assertOk()
            ->assertJsonPath('data.continue_learning.unit_id', $visibleUnit->id)
            ->assertJsonPath('data.continue_learning.remaining_duration', null);
    }

    // AB-08, AB-11: private material images require consent and are limited to published modules.
    public function test_material_image_requires_consent(): void
    {
        Storage::fake('local');
        $withoutConsent = $this->learner(consentGiven: false);
        $draft = $this->module(status: 'draft');
        $draftUnit = $this->unit($draft, 1);
        $image = '123e4567-e89b-12d3-a456-426614174000.png';
        Storage::disk('local')->put("unit-materials/{$draftUnit->id}/{$image}", 'image');
        $draftUnit->update([
            'reading_content' => "<p>Materi</p><img src=\"/admin/units/{$draftUnit->id}/material/images/{$image}\" alt=\"Gambar\">",
        ]);
        $url = "/api/units/{$draftUnit->id}/material/images/{$image}";

        $this->withToken($this->token($withoutConsent))->get($url)
            ->assertForbidden()
            ->assertJsonPath('code', 'consent_required');
    }

    // AB-08: Learners cannot fetch private images belonging to draft modules.
    public function test_material_image_cannot_be_fetched_from_draft(): void
    {
        Storage::fake('local');
        $learner = $this->learner();
        $draft = $this->module(status: 'draft');
        $draftUnit = $this->unit($draft, 1);
        $image = '123e4567-e89b-12d3-a456-426614174000.png';
        Storage::disk('local')->put("unit-materials/{$draftUnit->id}/{$image}", 'image');
        $draftUnit->update([
            'reading_content' => "<p>Materi</p><img src=\"/admin/units/{$draftUnit->id}/material/images/{$image}\" alt=\"Gambar\">",
        ]);
        $url = "/api/units/{$draftUnit->id}/material/images/{$image}";

        $this->withToken($this->token($learner))->get($url)->assertNotFound();
    }

    // AB-08: published-module images stay protected and can be served to a consented Learner.
    public function test_material_image_is_available_for_published_module(): void
    {
        Storage::fake('local');
        $learner = $this->learner();
        $published = $this->module();
        $publishedUnit = $this->unit($published, 1);
        $image = '123e4567-e89b-12d3-a456-426614174000.png';
        Storage::disk('local')->put("unit-materials/{$publishedUnit->id}/{$image}", 'image');
        $publishedUnit->update([
            'reading_content' => "<p>Materi</p><img src=\"/admin/units/{$publishedUnit->id}/material/images/{$image}\" alt=\"Gambar\">",
        ]);

        $this->withToken($this->token($learner))
            ->get("/api/units/{$publishedUnit->id}/material/images/{$image}")
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    // AC-17, AC-19: demo data covers partial progress after pre-test and a Learner without pre-test.
    public function test_demo_seeder_provides_completed_and_missing_pretest_scenarios(): void
    {
        User::factory()->create(['role' => Role::Admin->value]);
        $this->seed(DemoHistorySeeder::class);

        $completedLearner = User::query()->where('email', 'riwayat1@sinau.test')->firstOrFail();
        $module = Module::query()->where('title', 'Dasar Pengelolaan Usaha')->firstOrFail();
        $this->assertTrue(TestAttempt::query()
            ->where('user_id', $completedLearner->id)
            ->where('module_id', $module->id)
            ->where('type', 'pre')
            ->whereNotNull('completed_at')
            ->exists());
        $this->assertSame(3, DB::table('learner_unit_progress')
            ->join('units', 'units.id', '=', 'learner_unit_progress.unit_id')
            ->where('learner_unit_progress.user_id', $completedLearner->id)
            ->where('units.module_id', $module->id)
            ->where('learner_unit_progress.is_completed', true)
            ->count());

        $learnerWithoutPreTest = User::query()->where('email', 'riwayat4@sinau.test')->firstOrFail();
        $this->assertFalse(TestAttempt::query()
            ->where('user_id', $learnerWithoutPreTest->id)
            ->where('type', 'pre')
            ->exists());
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
        return $user->createToken('learner-test')->plainTextToken;
    }

    private function module(
        string $status = 'published',
        ?Carbon $activeFrom = null,
        ?Carbon $activeUntil = null,
    ): Module {
        $admin = User::factory()->create(['role' => Role::Admin->value]);

        return Module::query()->create([
            'title' => 'Modul '.uniqid(),
            'description' => 'Deskripsi modul.',
            'learning_objectives' => 'Memahami materi.',
            'status' => $status,
            'created_by' => $admin->id,
            'active_from' => $activeFrom ?? today()->subDay(),
            'active_until' => $activeUntil ?? today()->addDays(30),
        ]);
    }

    private function unit(
        Module $module,
        int $sequence,
        bool $active = true,
        ?int $duration = 300,
        string $videoUrl = 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
    ): Unit {
        return Unit::query()->create([
            'module_id' => $module->id,
            'title' => "Unit {$sequence}",
            'learning_objective' => 'Memahami tujuan unit.',
            'video_url' => $videoUrl,
            'reading_content' => '<p>Materi unit.</p>',
            'sequence_order' => $sequence,
            'duration' => $duration,
            'is_active' => $active,
        ]);
    }

    private function completePreTest(User $learner, Module $module, string $type = 'pre'): void
    {
        TestAttempt::query()->create([
            'user_id' => $learner->id,
            'module_id' => $module->id,
            'type' => $type,
            'score' => 50,
            'completed_at' => now(),
        ]);
    }
}
