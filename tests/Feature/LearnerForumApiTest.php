<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\ForumPost;
use App\Models\Module;
use App\Models\TestAttempt;
use App\Models\Unit;
use App\Models\User;
use App\Notifications\ForumReportNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LearnerForumApiTest extends TestCase
{
    use RefreshDatabase;

    // FR-L31, AB-06, EC-09, AC-32: only a completed pre-test unlocks the forum.
    public function test_forum_stays_locked_until_pretest_is_completed(): void
    {
        $learner = $this->learner();
        $module = $this->module();
        $this->preTest($learner, $module, completed: false);
        $token = $this->token($learner);

        $this->withToken($token)->getJson("/api/modules/{$module->id}/forum")
            ->assertForbidden()
            ->assertJsonPath('code', 'forum_locked')
            ->assertJsonPath('message', 'Kerjakan pre-test dulu untuk membuka forum modul.');

        TestAttempt::query()
            ->where('user_id', $learner->id)
            ->where('module_id', $module->id)
            ->update(['completed_at' => now()]);

        $this->withToken($token)->getJson("/api/modules/{$module->id}/forum")->assertOk();
    }

    // AB-11, FR-S02: forum endpoints require consent.
    public function test_forum_requires_consent(): void
    {
        $withoutConsent = $this->learner(consentGiven: false);
        $published = $this->module();
        $this->withToken($this->token($withoutConsent))
            ->getJson("/api/modules/{$published->id}/forum")
            ->assertForbidden()
            ->assertJsonPath('code', 'consent_required');
    }

    // FR-L31, FR-L38, AC-66: non-published or inactive modules do not expose a learner forum.
    public function test_non_published_or_inactive_module_forum_is_not_available(): void
    {
        $learner = $this->learner();
        $token = $this->token($learner);

        foreach (['draft', 'submitted', 'revision_required', 'approved'] as $status) {
            $module = $this->module(status: $status);
            $this->withToken($token)
                ->getJson("/api/modules/{$module->id}/forum")
                ->assertNotFound()
                ->assertJsonPath('code', 'forum_unavailable');
        }

        $expiredModule = $this->module();
        $expiredModule->update(['active_until' => today()->subDay()]);
        $this->withToken($token)
            ->getJson("/api/modules/{$expiredModule->id}/forum")
            ->assertNotFound()
            ->assertJsonPath('code', 'forum_unavailable');
    }

    // FR-L31, FR-L34: list topics newest first with unit labels and reply counts.
    public function test_topic_list_is_paginated_and_includes_display_metadata(): void
    {
        $learner = $this->learner();
        $module = $this->module();
        $this->preTest($learner, $module);
        $unit = $this->unit($module);
        $older = $this->createPost($module, $learner, 'Topik lama', unit: $unit, createdAt: now()->subDay());
        $newer = $this->createPost($module, $learner, str_repeat('T', 170), createdAt: now());
        $this->createPost($module, $learner, 'Balasan', parent: $newer);

        $this->withToken($this->token($learner))
            ->getJson("/api/modules/{$module->id}/forum?per_page=1")
            ->assertOk()
            ->assertJsonPath('data.0.id', $newer->id)
            ->assertJsonPath('data.0.content_preview', str_repeat('T', 157).'...')
            ->assertJsonPath('data.0.reply_count', 1)
            ->assertJsonPath('data.0.author.name', $learner->name)
            ->assertJsonPath('data.0.author.is_instructor', false)
            ->assertJsonPath('data.0.author.is_teacher', false)
            ->assertJsonPath('meta.per_page', 1)
            ->assertJsonPath('meta.total', 2);

        $this->assertDatabaseHas('forum_posts', ['id' => $older->id]);
        $this->assertSame($unit->id, $older->fresh()->unit_id);
    }

    // FR-L34, AC-33: topic details paginate replies in ascending order and mark Admin as Pengajar.
    public function test_topic_detail_shows_authors_and_paginated_replies_in_time_order(): void
    {
        $learner = $this->learner();
        $admin = $this->admin();
        $module = $this->module();
        $this->preTest($learner, $module);
        $topic = $this->createPost($module, $learner, 'Topik pertanyaan', createdAt: now()->subDays(2));
        $late = $this->createPost($module, $admin, 'Balasan Admin', parent: $topic, createdAt: now());
        $early = $this->createPost($module, $learner, 'Balasan Learner', parent: $topic, createdAt: now()->subDay());

        $this->withToken($this->token($learner))
            ->getJson("/api/forum/posts/{$topic->id}?per_page=1")
            ->assertOk()
            ->assertJsonPath('data.content', 'Topik pertanyaan')
            ->assertJsonPath('data.author.name', $learner->name)
            ->assertJsonPath('data.author.is_instructor', false)
            ->assertJsonPath('data.reply_count', 2)
            ->assertJsonPath('data.replies.data.0.id', $early->id)
            ->assertJsonPath('data.replies.data.0.parent_id', $topic->id)
            ->assertJsonPath('data.replies.meta.total', 2);

        $this->withToken($this->token($learner))
            ->getJson("/api/forum/posts/{$topic->id}?page=2&per_page=1")
            ->assertOk()
            ->assertJsonPath('data.replies.data.0.id', $late->id)
            ->assertJsonPath('data.replies.data.0.author.name', $admin->name)
            ->assertJsonPath('data.replies.data.0.author.is_instructor', true)
            ->assertJsonPath('data.replies.data.0.author.is_teacher', true);
    }

    // FR-L32, AB-16: topic text is sanitized plain text, bounded, and tied only to this module's units.
    public function test_topic_creation_trims_text_and_rejects_empty_long_or_foreign_unit_content(): void
    {
        $learner = $this->learner();
        $module = $this->module();
        $otherModule = $this->module();
        $unit = $this->unit($module);
        $foreignUnit = $this->unit($otherModule);
        $this->preTest($learner, $module);
        $token = $this->token($learner);
        $url = "/api/modules/{$module->id}/forum/topics";

        $this->withToken($token)->postJson($url, [
            'content' => '  <b>Teks sebagai tulisan</b>  ',
            'unit_id' => $unit->id,
        ])->assertCreated()
            ->assertJsonPath('data.content', 'Teks sebagai tulisan')
            ->assertJsonMissing(['content' => '<b>Teks sebagai tulisan</b>']);
        $this->assertDatabaseHas('forum_posts', [
            'module_id' => $module->id,
            'user_id' => $learner->id,
            'content' => 'Teks sebagai tulisan',
            'unit_id' => $unit->id,
        ]);
        $this->withToken($token)->postJson($url, [
            'content' => '<script>alert(1)</script>Topik aman',
        ])->assertCreated()
            ->assertJsonPath('data.content', 'alert(1)Topik aman')
            ->assertDontSee('<script>', false);

        $this->withToken($token)->postJson($url, ['content' => '   '])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Topik wajib diisi.');
        $this->withToken($token)->postJson($url, ['content' => str_repeat('x', 1001)])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Topik maksimal 1000 karakter.');
        $this->withToken($token)->postJson($url, [
            'content' => 'Unit yang tidak sesuai',
            'unit_id' => $foreignUnit->id,
        ])->assertUnprocessable()
            ->assertJsonPath('message', 'Unit tidak ditemukan pada modul ini.');
    }

    // FR-L33, AC-33: learners can reply to a topic but not to another reply.
    public function test_reply_must_target_a_topic_and_is_stored_directly_on_it(): void
    {
        $learner = $this->learner();
        $module = $this->module();
        $this->preTest($learner, $module);
        $topic = $this->createPost($module, $this->learner(), 'Topik');
        $token = $this->token($learner);

        $this->withToken($token)->postJson("/api/forum/posts/{$topic->id}/replies", [
            'content' => '  Balasan pertama  ',
        ])->assertCreated()
            ->assertJsonPath('data.content', 'Balasan pertama')
            ->assertJsonPath('data.author.name', $learner->name);

        $reply = ForumPost::query()->where('parent_id', $topic->id)->firstOrFail();
        $this->withToken($token)->postJson("/api/forum/posts/{$reply->id}/replies", [
            'content' => 'Balasan bertingkat',
        ])->assertNotFound();
        $this->withToken($token)->postJson("/api/forum/posts/{$topic->id}/replies", [
            'content' => str_repeat('b', 1001),
        ])->assertUnprocessable()
            ->assertJsonPath('message', 'Balasan maksimal 1000 karakter.');
    }

    // FR-L35, AC-34: reports stay pending and leave reported content visible to Learner and Admin.
    public function test_report_is_pending_and_visible_in_admin_inbox_without_hiding_content(): void
    {
        $reporter = $this->learner();
        $author = $this->learner();
        $admin = $this->admin();
        $module = $this->module();
        $this->preTest($reporter, $module);
        $topic = $this->createPost($module, $author, 'Konten yang dilaporkan');
        $token = $this->token($reporter);

        $response = $this->withToken($token)
            ->postJson("/api/forum/posts/{$topic->id}/report", ['reason' => 'Mohon ditinjau.'])
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending');
        $this->assertDatabaseHas('forum_reports', [
            'post_id' => $topic->id,
            'reported_by' => $reporter->id,
            'reason' => 'Mohon ditinjau.',
            'status' => 'pending',
        ]);
        $reply = $this->createPost($module, $author, 'Balasan yang dilaporkan', parent: $topic);
        $this->withToken($token)
            ->postJson("/api/forum/posts/{$reply->id}/report", ['reason' => 'Balasan perlu ditinjau.'])
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending');
        $this->assertDatabaseCount('forum_reports', 2);

        $this->withToken($this->token($reporter))
            ->getJson("/api/forum/posts/{$topic->id}")
            ->assertOk()
            ->assertJsonPath('data.content', 'Konten yang dilaporkan');

        $this->actingAs($admin)
            ->get(route('admin.forum-reports.index', ['status' => 'pending']))
            ->assertOk()
            ->assertSee('Mohon ditinjau.')
            ->assertSee('Konten yang dilaporkan');
        $this->assertSame(201, $response->status());
        $this->assertSame(2, $admin->notifications()->where('type', ForumReportNotification::class)->count());
    }

    // FR-L35, EC-11: a duplicate report is rejected with a friendly recorded message.
    public function test_report_duplicate_is_rejected_with_friendly_message(): void
    {
        $reporter = $this->learner();
        $author = $this->learner();
        $admin = $this->admin();
        $module = $this->module();
        $this->preTest($reporter, $module);
        $topic = $this->createPost($module, $author, 'Topik dilaporkan');
        $token = $this->token($reporter);
        $url = "/api/forum/posts/{$topic->id}/report";

        $this->withToken($token)->postJson($url, ['reason' => 'Mohon tinjau.'])->assertCreated();
        $this->withToken($token)->postJson($url, ['reason' => 'Alasan kedua.'])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Laporan Anda untuk posting ini sudah tercatat.');
        $this->assertDatabaseCount('forum_reports', 1);
        $this->assertSame(1, $admin->notifications()->count());
    }

    // FR-L35, AB-16: a report reason is required and whitespace-only reasons are rejected.
    public function test_report_reason_is_required(): void
    {
        $reporter = $this->learner();
        $author = $this->learner();
        $module = $this->module();
        $this->preTest($reporter, $module);
        $topic = $this->createPost($module, $author, 'Topik dengan laporan');

        $this->withToken($this->token($reporter))
            ->postJson("/api/forum/posts/{$topic->id}/report", ['reason' => '   '])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Alasan laporan wajib diisi.');
        $this->assertDatabaseCount('forum_reports', 0);
    }

    // FR-L35: learners cannot report their own posts.
    public function test_learner_cannot_report_own_post(): void
    {
        $learner = $this->learner();
        $module = $this->module();
        $this->preTest($learner, $module);
        $topic = $this->createPost($module, $learner, 'Topik milik sendiri');

        $this->withToken($this->token($learner))
            ->postJson("/api/forum/posts/{$topic->id}/report", ['reason' => 'Alasan'])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Anda tidak dapat melaporkan posting milik sendiri.');
        $this->assertDatabaseCount('forum_reports', 0);
    }

    // FR-L34, keputusan Forum Learner: deleted authors never expose their prior display names.
    public function test_deleted_author_is_returned_as_a_safe_anonymous_label(): void
    {
        $learner = $this->learner();
        $author = $this->learner();
        $author->update(['name' => 'Nama Rahasia']);
        $module = $this->module();
        $this->preTest($learner, $module);
        $topic = $this->createPost($module, $author, 'Topik anonim');
        $author->delete();

        $this->withToken($this->token($learner))
            ->getJson("/api/forum/posts/{$topic->id}")
            ->assertOk()
            ->assertJsonPath('data.author.name', 'Pengguna dihapus')
            ->assertDontSee('Nama Rahasia');
    }

    // FR-L35, AC-35, EC-10: Learner forum routes expose no update or deletion methods.
    public function test_learner_cannot_update_or_delete_forum_content(): void
    {
        $learner = $this->learner();
        $module = $this->module();
        $this->preTest($learner, $module);
        $topic = $this->createPost($module, $this->learner(), 'Topik terkunci');
        $token = $this->token($learner);
        $urls = [
            "/api/modules/{$module->id}/forum",
            "/api/modules/{$module->id}/forum/topics",
            "/api/forum/posts/{$topic->id}",
        ];

        foreach ($urls as $url) {
            foreach (['PUT', 'PATCH', 'DELETE'] as $method) {
                $response = $this->withToken($token)->json($method, $url, ['content' => 'Diubah']);
                $this->assertContains($response->status(), [404, 405]);
            }
        }
    }

    // FR-L38, AC-66: archived forums stay readable after pre-test but reject every write.
    public function test_archived_forum_is_read_only_for_a_learner_who_completed_pretest(): void
    {
        $learner = $this->learner();
        $author = $this->learner();
        $module = $this->module();
        $this->preTest($learner, $module);
        $topic = $this->createPost($module, $author, 'Topik yang tetap dapat dibaca');
        $reply = $this->createPost($module, $author, 'Balasan yang tetap dapat dibaca', parent: $topic);
        $module->update(['status' => 'archived']);
        $token = $this->token($learner);

        $this->withToken($token)->getJson("/api/modules/{$module->id}/forum")
            ->assertOk()
            ->assertJsonPath('data.0.id', $topic->id);
        $this->withToken($token)->getJson("/api/forum/posts/{$topic->id}")
            ->assertOk()
            ->assertJsonPath('data.replies.data.0.id', $reply->id);

        $this->withToken($token)->postJson("/api/modules/{$module->id}/forum/topics", [
            'content' => 'Topik baru',
        ])->assertForbidden()
            ->assertJsonPath('code', 'forum_read_only');
        $this->withToken($token)->postJson("/api/forum/posts/{$topic->id}/replies", [
            'content' => 'Balasan baru',
        ])->assertForbidden()
            ->assertJsonPath('code', 'forum_read_only');
        $this->withToken($token)->postJson("/api/forum/posts/{$topic->id}/report", [
            'reason' => 'Mohon ditinjau.',
        ])->assertForbidden()
            ->assertJsonPath('code', 'forum_read_only');

        $this->assertDatabaseCount('forum_posts', 2);
        $this->assertDatabaseCount('forum_reports', 0);
    }

    // FR-L38, AC-66: archived forum reads remain locked until the Learner completes pre-test.
    public function test_archived_forum_requires_pretest_before_reading(): void
    {
        $learner = $this->learner();
        $module = $this->module();
        $module->update(['status' => 'archived']);

        $this->withToken($this->token($learner))
            ->getJson("/api/modules/{$module->id}/forum")
            ->assertForbidden()
            ->assertJsonPath('code', 'forum_locked')
            ->assertJsonPath('message', 'Kerjakan pre-test dulu untuk membuka forum modul.');
    }

    // FR-L35: each forum write endpoint limits requests to five per minute per Learner.
    public function test_topic_reply_and_report_writes_are_throttled_per_user(): void
    {
        $learner = $this->learner();
        $author = $this->learner();
        $module = $this->module();
        $this->preTest($learner, $module);
        $token = $this->token($learner);
        $otherTopics = collect(range(1, 6))
            ->map(fn (int $number): ForumPost => $this->createPost($module, $author, "Target laporan {$number}"));

        $topicUrl = "/api/modules/{$module->id}/forum/topics";
        for ($count = 1; $count <= 5; $count++) {
            $this->withToken($token)->postJson($topicUrl, ['content' => "Topik {$count}"])->assertCreated();
        }
        $this->withToken($token)->postJson($topicUrl, ['content' => 'Topik keenam'])
            ->assertTooManyRequests()
            ->assertJsonPath('message', 'Terlalu banyak membuat topik. Silakan coba lagi beberapa saat.');

        $replyUrl = "/api/forum/posts/{$otherTopics[0]->id}/replies";
        for ($count = 1; $count <= 5; $count++) {
            $this->withToken($token)->postJson($replyUrl, ['content' => "Balasan {$count}"])->assertCreated();
        }
        $this->withToken($token)->postJson($replyUrl, ['content' => 'Balasan keenam'])
            ->assertTooManyRequests()
            ->assertJsonPath('message', 'Terlalu banyak mengirim balasan. Silakan coba lagi beberapa saat.');

        foreach ($otherTopics->take(5) as $topic) {
            $this->withToken($token)
                ->postJson("/api/forum/posts/{$topic->id}/report", ['reason' => 'Mohon ditinjau.'])
                ->assertCreated();
        }
        $this->withToken($token)
            ->postJson("/api/forum/posts/{$otherTopics[5]->id}/report", ['reason' => 'Mohon ditinjau.'])
            ->assertTooManyRequests()
            ->assertJsonPath('message', 'Terlalu banyak mengirim laporan. Silakan coba lagi beberapa saat.');
    }

    private function learner(bool $consentGiven = true): User
    {
        return User::factory()->create([
            'role' => Role::Learner->value,
            'consent_given' => $consentGiven,
            'consent_at' => $consentGiven ? now() : null,
        ]);
    }

    private function admin(): User
    {
        return User::factory()->create([
            'role' => Role::Admin->value,
            'is_temp_password' => false,
        ]);
    }

    private function module(string $status = 'published'): Module
    {
        return Module::query()->create([
            'title' => 'Modul Forum '.uniqid(),
            'description' => 'Deskripsi modul forum.',
            'status' => $status,
            'created_by' => $this->admin()->id,
            'active_from' => today()->subDay(),
            'active_until' => today()->addDays(30),
        ]);
    }

    private function unit(Module $module): Unit
    {
        return Unit::query()->create([
            'module_id' => $module->id,
            'title' => 'Unit Forum',
            'video_url' => 'https://example.test/video.mp4',
            'reading_content' => 'Materi.',
            'sequence_order' => 1,
        ]);
    }

    private function preTest(User $learner, Module $module, bool $completed = true): TestAttempt
    {
        return TestAttempt::query()->create([
            'user_id' => $learner->id,
            'module_id' => $module->id,
            'type' => 'pre',
            'score' => 50,
            'completed_at' => $completed ? now() : null,
        ]);
    }

    private function createPost(
        Module $module,
        User $author,
        string $content,
        ?ForumPost $parent = null,
        ?Unit $unit = null,
        mixed $createdAt = null,
    ): ForumPost {
        $post = ForumPost::query()->create([
            'module_id' => $module->id,
            'unit_id' => $unit?->id,
            'user_id' => $author->id,
            'parent_id' => $parent?->id,
            'content' => $content,
        ]);

        if ($createdAt !== null) {
            $post->forceFill(['created_at' => $createdAt])->save();
        }

        return $post;
    }

    private function token(User $user): string
    {
        return $user->createToken('learner-forum-test')->plainTextToken;
    }
}
