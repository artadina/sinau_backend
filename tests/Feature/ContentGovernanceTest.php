<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Module;
use App\Models\User;
use App\Notifications\ModuleGovernanceNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ContentGovernanceTest extends TestCase
{
    use RefreshDatabase;

    // PS-01–PS-20: automatic standards prevent incomplete content from entering review.
    public function test_incomplete_module_cannot_be_submitted(): void
    {
        $admin = $this->admin();
        $module = $this->module($admin);

        $this->actingAs($admin)
            ->post(route('admin.modules.submit', $module), ['copyright_confirmation' => '1'])
            ->assertSessionHasErrors(['quality_gate']);

        $this->assertDatabaseHas('modules', ['id' => $module->id, 'status' => 'draft']);
        $this->assertDatabaseMissing('module_reviews', ['module_id' => $module->id, 'action' => 'submitted']);
    }

    // PS-16: the server Quality Gate accepts two-option questions and keeps the single answer key.
    public function test_quality_gate_accepts_two_options_for_multiple_choice_questions(): void
    {
        $admin = $this->admin();
        $module = $this->completeModule($admin);
        $options = ['A' => 'Pilihan pertama', 'B' => 'Pilihan kedua'];

        $module->testQuestions()->update(['options' => json_encode($options)]);
        $module->units()->with('quizzes')->get()->each(
            fn ($unit) => $unit->quizzes()->update(['options' => json_encode($options)]),
        );

        $checks = app(\App\Services\ModuleQualityGate::class)->inspect($module);

        $this->assertTrue($checks['PS-16']['passed']);
    }

    // PS-17: identical normalized questions across pre/post banks are no longer a gate failure.
    public function test_quality_gate_allows_matching_pretest_and_posttest_questions(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-07 12:00:00'));
        $module = $this->completeModule($this->admin());
        $pre = $module->testQuestions()->where('type', 'pre')->firstOrFail();
        $post = $module->testQuestions()->where('type', 'post')->firstOrFail();
        $post->update(['question_text' => $pre->question_text]);

        $checks = app(\App\Services\ModuleQualityGate::class)->inspect($module);

        $this->assertArrayNotHasKey('PS-17', $checks);
        $this->assertSame([], app(\App\Services\ModuleQualityGate::class)->failed($checks));
    }

    // FR-S05, FR-SA07, PS-23–PS-30: role and ownership checks are enforced by server routes.
    public function test_module_content_access_is_role_and_owner_restricted(): void
    {
        $owner = $this->admin();
        $otherAdmin = $this->admin();
        $superadmin = $this->superadmin();
        $module = $this->completeModule($owner);
        $unit = $module->units()->firstOrFail();
        $image = '123e4567-e89b-12d3-a456-426614174000.png';
        Storage::fake('local');
        Storage::disk('local')->put("unit-materials/{$unit->id}/{$image}", 'image');

        $this->actingAs($owner)->get(route('admin.modules.show', $module))->assertOk();
        $this->actingAs($otherAdmin)->get(route('admin.modules.show', $module))->assertNotFound();
        $this->put(route('admin.modules.update', $module), ['title' => 'Judul berbeda'])
            ->assertNotFound();
        $this->actingAs($superadmin)->get(route('admin.modules.show', $module))->assertForbidden();
        $this->get(route('superadmin.modules.show', $module))
            ->assertOk()
            ->assertSee('Pratinjau hanya-baca')
            ->assertDontSee(route('admin.modules.edit', $module));
        $this->get(route('superadmin.modules.units.material-images.show', [$module, $unit, $image]))
            ->assertOk();
        $this->put(route('admin.modules.update', $module), ['title' => 'Judul diubah Superadmin'])
            ->assertForbidden();
        $this->actingAs($owner)
            ->post(route('superadmin.modules.approve', $module), [])
            ->assertForbidden();
        $this->actingAs($superadmin)
            ->get('/admin/results')
            ->assertForbidden();
        $this->put("/admin/modules/{$module->id}/units/1", [])->assertForbidden();
    }

    // FR-SA07: module review remains under Kelola Modul below the account navigation section.
    public function test_superadmin_module_menu_is_grouped_after_account_menu(): void
    {
        $response = $this->actingAs($this->superadmin())
        ->get(route('superadmin.modules.index'))
        ->assertOk()
        ->assertSee('Kelola Akun')
        ->assertSee('Kelola Modul')
        ->assertSee('Antrean modul')
        ->assertSee('Antrean review');

        $content = $response->getContent();
        $accountSection = strpos($content, '>Kelola Akun</p>');
        $moduleSection = strpos($content, '>Kelola Modul</p>');
        $moduleQueue = strpos($content, '>Antrean modul</span>');
        $this->assertLessThan($moduleSection, $accountSection);
        $this->assertLessThan($moduleQueue, $moduleSection);
    }

    // PS-01–PS-22, PS-29: accepted copyright ownership and valid standards create a review record.
    public function test_valid_module_submission_is_locked_and_notifies_superadmins(): void
    {
        $admin = $this->admin();
        $superadmin = $this->superadmin();
        $module = $this->completeModule($admin);

        $this->actingAs($admin)
            ->post(route('admin.modules.submit', $module), ['copyright_confirmation' => '1'])
            ->assertRedirect(route('admin.modules.show', $module));

        $this->assertDatabaseHas('modules', ['id' => $module->id, 'status' => 'submitted']);
        $this->assertDatabaseHas('module_reviews', [
            'module_id' => $module->id,
            'action' => 'submitted',
            'status_from' => 'draft',
            'status_to' => 'submitted',
        ]);
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $superadmin->id,
            'type' => \App\Notifications\ModuleGovernanceNotification::class,
        ]);
        $this->post(route('admin.modules.units.store', $module), [])->assertForbidden();
    }

    // PS-29: dropdown actions mark a notification read and bulk-read stays recipient-scoped.
    public function test_notification_dropdown_and_read_all_are_recipient_scoped(): void
    {
        $admin = $this->admin();
        $otherAdmin = $this->admin();
        $superadmin = $this->superadmin();
        $module = $this->completeModule($admin);
        $notification = new ModuleGovernanceNotification('approved', 'Modul disetujui.', $module->id);
        $admin->notify($notification);
        $adminNotification = $admin->notifications()->latest()->firstOrFail();
        $otherAdmin->notify(new ModuleGovernanceNotification('submitted', 'Modul diajukan.', $module->id));
        $superadmin->notify(new ModuleGovernanceNotification('submitted', 'Pengajuan masuk.', $module->id));

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Buka notifikasi')
            ->assertSee('Tandai semua terbaca')
            ->assertSee('Modul disetujui.');

        $this->post(route('admin.notifications.read', $adminNotification->id))
            ->assertRedirect(route('admin.modules.show', $module));
        $this->assertDatabaseHas('notifications', [
            'id' => $adminNotification->id,
            'notifiable_id' => $admin->id,
        ]);
        $this->assertNotNull($admin->notifications()->findOrFail($adminNotification->id)->read_at);

        $admin->notify(new ModuleGovernanceNotification('extension', 'Perpanjangan diproses.', $module->id));
        $adminUnread = $admin->unreadNotifications()->latest()->firstOrFail();
        $this->post(route('admin.notifications.read-all'))
            ->assertSessionHas('status', 'Semua notifikasi ditandai sudah dibaca.');

        $this->assertNotNull($admin->notifications()->findOrFail($adminUnread->id)->read_at);
        $this->assertSame(1, $superadmin->unreadNotifications()->count());
    }

    // PS-23–PS-29: Superadmin approval is auditable and not exposed through Admin routes.
    public function test_superadmin_can_approve_after_manual_checks_and_takedown(): void
    {
        $admin = $this->admin();
        $superadmin = $this->superadmin();
        $module = $this->completeModule($admin);
        $this->submit($admin, $module);

        $this->actingAs($superadmin)
            ->post(route('superadmin.modules.approve', $module), [
                'policy_checks' => [
                    'accurate' => '1',
                    'safe' => '1',
                    'copyright' => '1',
                    'privacy' => '1',
                ],
            ])
            ->assertRedirect(route('superadmin.modules.show', $module));

        $module->refresh();
        $this->assertSame('published', $module->status);
        $this->assertSame($superadmin->id, $module->approved_by);
        $this->assertDatabaseHas('module_reviews', ['module_id' => $module->id, 'action' => 'approved']);
        $this->assertDatabaseHas('notifications', ['notifiable_id' => $admin->id]);
        $this->get('/admin/results')->assertForbidden();

        $this->post(route('superadmin.modules.takedown', $module), ['reason' => 'Konten perlu segera ditinjau.'])
            ->assertRedirect();
        $this->assertDatabaseHas('modules', ['id' => $module->id, 'status' => 'archived']);
        $this->assertSame(0, Module::published()->whereKey($module->id)->count());
        $this->assertDatabaseHas('module_reviews', ['module_id' => $module->id, 'action' => 'takedown']);
    }

    // PS-20: viable late submissions publish today while preserving their original end date.
    public function test_superadmin_approves_a_late_submission_by_shifting_its_start_date(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-06 12:00:00'));
        $admin = $this->admin();
        $superadmin = $this->superadmin();
        $module = $this->completeModule($admin, [
            'active_from' => '2026-12-06',
            'active_until' => '2027-01-20',
        ]);
        $oldEnd = $module->active_until->toDateString();
        $this->submit($admin, $module);

        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-07 12:00:00'));
        $this->actingAs($superadmin)
            ->get(route('superadmin.modules.show', $module))
            ->assertOk()
            ->assertSee('Jika disetujui, modul akan tayang hari ini');

        $this->post(route('superadmin.modules.approve', $module), [
            'policy_checks' => [
                'accurate' => '1',
                'safe' => '1',
                'copyright' => '1',
                'privacy' => '1',
            ],
        ])->assertRedirect(route('superadmin.modules.show', $module))
            ->assertSessionHas('status', 'Modul berhasil disetujui dan tanggal tayangnya diubah menjadi hari ini.');

        $this->assertSame('published', $module->fresh()->status);
        $this->assertSame('2026-12-07', $module->fresh()->active_from->toDateString());
        $this->assertSame($oldEnd, $module->fresh()->active_until->toDateString());
        $this->assertDatabaseHas('module_reviews', [
            'module_id' => $module->id,
            'action' => 'publication_date_adjusted',
            'metadata->old_active_from' => '2026-12-06',
            'metadata->new_active_from' => '2026-12-07',
        ]);
        $notification = $admin->notifications()->latest()->firstOrFail();
        $this->assertSame('publication_date_adjusted', $notification->data['event']);
        $this->assertStringContainsString('6 Des 2026 menjadi 7 Des 2026', $notification->data['message']);
    }

    // PS-19, PS-20: late approvals with under 30 days remaining are returned with the required revision note.
    public function test_superadmin_must_request_revision_when_late_period_has_less_than_thirty_days(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-06 12:00:00'));
        $admin = $this->admin();
        $superadmin = $this->superadmin();
        $module = $this->completeModule($admin, [
            'active_from' => '2026-12-07',
            'active_until' => '2027-01-06',
        ]);
        $this->submit($admin, $module);

        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-08 12:00:00'));
        $this->actingAs($superadmin)
            ->get(route('superadmin.modules.show', $module))
            ->assertOk()
            ->assertSee('sisa periode aktif kurang dari 30 hari')
            ->assertSee('disabled', false)
            ->assertSee('Periode aktif perlu diperbarui karena tanggal mulai sudah terlewat.');

        $this->post(route('superadmin.modules.approve', $module), [
            'policy_checks' => [
                'accurate' => '1',
                'safe' => '1',
                'copyright' => '1',
                'privacy' => '1',
            ],
        ])->assertRedirect(route('superadmin.modules.show', $module));

        $this->assertSame('revision_required', $module->fresh()->status);
        $review = $module->reviews()->where('action', 'revision_requested')->firstOrFail();
        $this->assertSame('Periode aktif perlu diperbarui karena tanggal mulai sudah terlewat.', $review->notes);
        $this->assertTrue($review->metadata['automatic']);
        $notification = $admin->notifications()->firstOrFail();
        $this->assertSame('revision_required', $notification->data['event']);
        $this->assertStringContainsString($review->notes, $notification->data['message']);
    }

    // PS-19, PS-20: expired active_until also forces a revision instead of shifting the start date.
    public function test_superadmin_must_request_revision_when_late_period_has_expired(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-06 12:00:00'));
        $admin = $this->admin();
        $superadmin = $this->superadmin();
        $module = $this->completeModule($admin, [
            'active_from' => '2026-12-07',
            'active_until' => '2027-01-06',
        ]);
        $this->submit($admin, $module);

        $this->travelTo(\Illuminate\Support\Carbon::parse('2027-01-07 12:00:00'));
        $this->actingAs($superadmin)
            ->post(route('superadmin.modules.approve', $module), [
                'policy_checks' => [
                    'accurate' => '1',
                    'safe' => '1',
                    'copyright' => '1',
                    'privacy' => '1',
                ],
            ])->assertRedirect(route('superadmin.modules.show', $module));

        $this->assertSame('revision_required', $module->fresh()->status);
        $this->assertDatabaseHas('module_reviews', [
            'module_id' => $module->id,
            'action' => 'revision_requested',
            'notes' => 'Periode aktif perlu diperbarui karena tanggal mulai sudah terlewat.',
        ]);
        $this->assertSame('2026-12-07', $module->fresh()->active_from->toDateString());
    }

    // PS-27: the queue groups and stably orders urgency using Jakarta calendar dates.
    public function test_review_queue_orders_late_today_and_upcoming_dates_and_filters_them(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-06 18:30:00', 'UTC'));
        $admin = $this->admin();
        $modules = [
            $this->completeModule($admin, [
                'title' => 'Antrean terlambat lama',
                'active_from' => '2026-12-03',
                'active_until' => '2027-01-02',
                'status' => 'submitted',
                'submitted_at' => '2026-12-06 12:00:00',
            ]),
            $this->completeModule($admin, [
                'title' => 'Antrean terlambat dekat',
                'active_from' => '2026-12-06',
                'active_until' => '2027-01-05',
                'status' => 'submitted',
                'submitted_at' => '2026-12-06 13:00:00',
            ]),
            $this->completeModule($admin, [
                'title' => 'Antrean tayang WIB hari ini',
                'active_from' => '2026-12-07',
                'active_until' => '2027-01-06',
                'status' => 'submitted',
                'submitted_at' => '2026-12-06 11:00:00',
            ]),
            $this->completeModule($admin, [
                'title' => 'Antrean tayang besok',
                'active_from' => '2026-12-08',
                'active_until' => '2027-01-07',
                'status' => 'submitted',
                'submitted_at' => '2026-12-06 10:00:00',
            ]),
            $this->completeModule($admin, [
                'title' => 'Antrean tayang mendatang',
                'active_from' => '2026-12-10',
                'active_until' => '2027-01-09',
                'status' => 'submitted',
                'submitted_at' => '2026-12-06 09:00:00',
            ]),
        ];
        $modules[0]->update(['submitted_at' => '2026-12-01 09:00:00']);
        $source = $this->completeModule($admin, ['status' => 'archived']);
        $modules[1]->update(['revision_of_id' => $source->id]);

        $response = $this->actingAs($this->superadmin())
            ->get(route('superadmin.modules.index'))
            ->assertOk()
            ->assertSee('Terlambat 4 hari')
            ->assertSee('Tayang hari ini')
            ->assertSee('Tayang besok')
            ->assertSee('Pengajuan ulang')
            ->assertSee('SLA 3 hari kerja terlewati');
        $content = $response->getContent();
        $queue = substr($content, strpos($content, '<h2 class="font-bold text-slate-900">Antrean review</h2>'));
        $positions = array_map(fn (string $title): int|false => strpos($queue, $title), [
            'Antrean terlambat lama',
            'Antrean terlambat dekat',
            'Antrean tayang WIB hari ini',
            'Antrean tayang besok',
            'Antrean tayang mendatang',
        ]);
        $this->assertSame($positions, array_values($positions));
        $sortedPositions = $positions;
        sort($sortedPositions);
        $this->assertSame($sortedPositions, $positions);

        $this->get(route('superadmin.modules.index', ['filter' => 'late']))
            ->assertOk()
            ->assertViewHas('submissions', fn ($submissions) => $submissions->total() === 2);
        $this->get(route('superadmin.modules.index', ['filter' => 'today']))
            ->assertOk()
            ->assertViewHas('submissions', fn ($submissions) => $submissions->total() === 1);
    }

    // PS-27, PS-29: one overdue notification is sent and audited per submitted module.
    public function test_schedule_notifies_superadmins_once_when_a_submission_becomes_late(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-07 12:00:00'));
        $superadmin = $this->superadmin();
        $module = $this->completeModule($this->admin(), [
            'status' => 'submitted',
            'active_from' => '2026-12-06',
            'active_until' => '2027-01-05',
        ]);

        $this->artisan('modules:process-governance-schedule')->assertExitCode(0);
        $this->artisan('modules:process-governance-schedule')->assertExitCode(0);

        $this->assertSame(
            1,
            $superadmin->notifications()->get()->filter(
                fn ($notification) => ($notification->data['event'] ?? null) === 'module_overdue',
            )->count(),
        );
        $this->assertDatabaseHas('module_reviews', [
            'module_id' => $module->id,
            'action' => 'overdue_notified',
        ]);
        $this->assertSame(1, $module->reviews()->where('action', 'overdue_notified')->count());
    }

    // FR-A17, PS-27: the near-publication warning is non-blocking for an Admin submission.
    public function test_admin_can_submit_with_a_nonblocking_near_publication_warning(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-07 12:00:00'));
        $admin = $this->admin();
        $module = $this->completeModule($admin, [
            'active_from' => '2026-12-09',
            'active_until' => '2027-01-08',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.modules.show', $module))
            ->assertOk()
            ->assertSee('Tanggal tayang sangat dekat. Review membutuhkan waktu hingga 3 hari kerja, sehingga modul mungkin belum tayang tepat waktu.');
        $this->post(route('admin.modules.submit', $module), ['copyright_confirmation' => '1'])
            ->assertRedirect(route('admin.modules.show', $module));
        $this->assertSame('submitted', $module->fresh()->status);
    }

    // PS-21, PS-29: future approvals stay approved until the active start date.
    public function test_superadmin_approval_schedules_future_publication(): void
    {
        $admin = $this->admin();
        $superadmin = $this->superadmin();
        $module = $this->completeModule($admin, [
            'active_from' => today()->addDay(),
            'active_until' => today()->addDays(31),
        ]);
        $this->submit($admin, $module);

        $this->actingAs($superadmin)
            ->post(route('superadmin.modules.approve', $module), [
                'policy_checks' => [
                    'accurate' => '1',
                    'safe' => '1',
                    'copyright' => '1',
                    'privacy' => '1',
                ],
            ])
            ->assertRedirect();
        $this->assertSame('approved', $module->fresh()->status);

        $this->travelTo(now()->addDay());
        $this->artisan('modules:process-governance-schedule')->assertExitCode(0);
        $this->assertSame('published', $module->fresh()->status);
    }

    // PS-30: published modules accept only the designated minor metadata edits.
    public function test_published_module_allows_only_minor_metadata_changes(): void
    {
        $admin = $this->admin();
        $superadmin = $this->superadmin();
        $module = $this->completeModule($admin, [
            'status' => 'published',
            'approved_by' => $superadmin->id,
            'approved_at' => now(),
        ]);

        $this->actingAs($admin)
            ->put(route('admin.modules.update', $module), [
                'title' => 'Koreksi Judul Governance',
                'description' => str_repeat('Deskripsi yang diperbarui untuk modul pembelajaran. ', 3),
            ])
            ->assertRedirect(route('admin.modules.show', $module));
        $this->assertSame('published', $module->fresh()->status);
        $this->assertDatabaseHas('module_reviews', [
            'module_id' => $module->id,
            'action' => 'minor_update',
        ]);

        $this->put(route('admin.modules.update', $module), [
            'title' => 'Judul Governance',
            'description' => 'Deskripsi valid.',
            'learning_objectives' => 'Konten yang tidak boleh diubah langsung.',
        ])->assertSessionHasErrors('learning_objectives');
    }

    // PS-28, PS-29: revision requests are auditable and return edit access only to the owner.
    public function test_revision_request_unlocks_owner_and_allows_resubmission(): void
    {
        $admin = $this->admin();
        $superadmin = $this->superadmin();
        $module = $this->completeModule($admin);
        $unit = $module->units()->firstOrFail();
        $this->submit($admin, $module);

        $this->actingAs($admin)
            ->get(route('admin.modules.units.create', $module))
            ->assertForbidden();

        $this->actingAs($superadmin)
            ->post(route('superadmin.modules.revision', $module), ['notes' => 'Tambahkan contoh yang lebih jelas.'])
            ->assertRedirect(route('superadmin.modules.show', $module));

        $this->assertDatabaseHas('module_reviews', [
            'module_id' => $module->id,
            'action' => 'revision_requested',
            'notes' => 'Tambahkan contoh yang lebih jelas.',
        ]);
        $this->assertSame('revision_required', $module->fresh()->status);
        $this->actingAs($admin)
            ->get(route('admin.units.quizzes.create', $unit))
            ->assertOk();
        $this->post(route('admin.modules.submit', $module), ['copyright_confirmation' => '1'])
            ->assertRedirect(route('admin.modules.show', $module));
        $this->assertSame('submitted', $module->fresh()->status);
        $this->assertDatabaseHas('module_reviews', ['module_id' => $module->id, 'action' => 'resubmitted']);
    }

    // PS-30: revisions isolate published content and archive the previous version after approval.
    public function test_significant_revision_copies_content_and_replaces_published_version(): void
    {
        $admin = $this->admin();
        $superadmin = $this->superadmin();
        $source = $this->completeModule($admin, [
            'status' => 'published',
            'approved_by' => $superadmin->id,
            'approved_at' => now(),
        ]);

        $this->actingAs($admin)
            ->post(route('admin.modules.revision', $source))
            ->assertRedirect();

        $revision = Module::query()->where('revision_of_id', $source->id)->firstOrFail();
        $this->assertSame('draft', $revision->status);
        $this->assertSame($source->units()->count(), $revision->units()->count());
        $this->assertSame($source->testQuestions()->count(), $revision->testQuestions()->count());
        $this->assertSame('published', $source->fresh()->status);

        $revision->update([
            'active_from' => today(),
            'active_until' => today()->addDays(30),
        ]);
        $this->submit($admin, $revision);
        $this->actingAs($superadmin)
            ->post(route('superadmin.modules.approve', $revision), [
                'policy_checks' => [
                    'accurate' => '1',
                    'safe' => '1',
                    'copyright' => '1',
                    'privacy' => '1',
                ],
            ])
            ->assertRedirect();

        $this->assertSame('published', $revision->fresh()->status);
        $this->assertSame('archived', $source->fresh()->status);
        $this->assertDatabaseHas('module_reviews', [
            'module_id' => $source->id,
            'action' => 'revision_replaced',
        ]);
    }

    // PS-21, PS-22, PS-29: scheduled publication, expiry, rejection, and reminders are idempotent.
    public function test_governance_schedule_publishes_archives_and_sends_reminders_once(): void
    {
        $admin = $this->admin();
        $superadmin = $this->superadmin();
        $scheduled = $this->completeModule($admin, [
            'status' => 'approved',
            'active_from' => today(),
            'active_until' => today()->addDays(14),
            'approved_by' => $superadmin->id,
            'approved_at' => now(),
        ]);
        $expired = $this->completeModule($admin, [
            'status' => 'published',
            'active_from' => today()->subDays(30),
            'active_until' => today()->subDay(),
            'approved_by' => $superadmin->id,
            'approved_at' => now()->subDays(31),
        ]);
        $nearExpiry = $this->completeModule($admin, [
            'status' => 'published',
            'active_from' => today()->subDays(30),
            'active_until' => today()->addDays(3),
            'approved_by' => $superadmin->id,
            'approved_at' => now()->subDays(31),
        ]);
        $extension = $expired->extensionRequests()->create([
            'requested_by' => $admin->id,
            'previous_active_until' => today()->subDay(),
            'requested_active_until' => today()->addDays(14),
            'reason' => 'Meminta waktu tambahan.',
            'status' => 'pending',
        ]);

        $this->artisan('modules:process-governance-schedule')->assertExitCode(0);
        $this->assertSame('published', $scheduled->fresh()->status);
        $this->assertSame('archived', $expired->fresh()->status);
        $this->assertSame('rejected', $extension->fresh()->status);
        $this->assertDatabaseHas('module_reminders', [
            'module_id' => $scheduled->id,
            'days_before' => 14,
            'active_until' => today()->addDays(14)->toDateString(),
        ]);
        $this->assertDatabaseHas('module_reminders', [
            'module_id' => $nearExpiry->id,
            'days_before' => 3,
            'active_until' => today()->addDays(3)->toDateString(),
        ]);

        $this->artisan('modules:process-governance-schedule')->assertExitCode(0);
        $this->assertDatabaseCount('module_reminders', 2);
    }

    // PS-22, PS-29: extension decisions are separate from the published module status.
    public function test_extension_waits_for_superadmin_and_records_the_decision(): void
    {
        $admin = $this->admin();
        $superadmin = $this->superadmin();
        $module = $this->completeModule($admin, [
            'status' => 'published',
            'active_from' => today()->subDays(1),
            'active_until' => today()->addDays(29),
            'approved_by' => $superadmin->id,
            'approved_at' => now(),
        ]);
        $newEnd = today()->addDays(60)->toDateString();

        $this->actingAs($admin)->post(route('admin.modules.extensions.store', $module), [
            'active_until' => $newEnd,
            'reason' => 'Materi masih dibutuhkan oleh peserta.',
        ])->assertRedirect(route('admin.modules.show', $module));
        $this->assertSame(today()->addDays(29)->toDateString(), $module->fresh()->active_until->toDateString());

        $extension = $module->extensionRequests()->firstOrFail();
        $this->actingAs($superadmin)
            ->post(route('superadmin.extensions.decision', $extension), ['decision' => 'approve'])
            ->assertRedirect(route('superadmin.modules.index'));

        $this->assertSame($newEnd, $module->fresh()->active_until->toDateString());
        $this->assertDatabaseHas('module_extension_requests', ['id' => $extension->id, 'status' => 'approved']);
        $this->assertDatabaseHas('module_reviews', ['module_id' => $module->id, 'action' => 'extension_approved']);

        $rejectedEnd = today()->addDays(90)->toDateString();
        $this->actingAs($admin)->post(route('admin.modules.extensions.store', $module), [
            'active_until' => $rejectedEnd,
            'reason' => 'Permintaan perpanjangan kedua.',
        ])->assertRedirect();
        $rejected = $module->extensionRequests()->where('status', 'pending')->firstOrFail();
        $this->actingAs($superadmin)
            ->post(route('superadmin.extensions.decision', $rejected), [
                'decision' => 'reject',
                'notes' => 'Periode tambahan tidak diperlukan.',
            ])
            ->assertRedirect(route('superadmin.modules.index'));
        $this->assertSame($newEnd, $module->fresh()->active_until->toDateString());
        $this->assertDatabaseHas('module_extension_requests', [
            'id' => $rejected->id,
            'status' => 'rejected',
            'decision_notes' => 'Periode tambahan tidak diperlukan.',
        ]);
    }

    // PS-22, PS-27: pending extensions have a separate tab ordered by the nearest active end date.
    public function test_extension_tab_orders_by_expiry_and_shows_days_remaining(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-07 12:00:00'));
        $admin = $this->admin();
        $superadmin = $this->superadmin();
        $nearExpiry = $this->completeModule($admin, [
            'title' => 'Perpanjangan yang segera berakhir',
            'status' => 'published',
            'active_from' => '2026-11-07',
            'active_until' => '2026-12-10',
            'approved_by' => $superadmin->id,
            'approved_at' => now()->subMonth(),
        ]);
        $farExpiry = $this->completeModule($admin, [
            'title' => 'Perpanjangan yang masih lama',
            'status' => 'published',
            'active_from' => '2026-11-17',
            'active_until' => '2026-12-20',
            'approved_by' => $superadmin->id,
            'approved_at' => now()->subMonth(),
        ]);
        foreach ([$nearExpiry, $farExpiry] as $module) {
            $module->extensionRequests()->create([
                'requested_by' => $admin->id,
                'previous_active_until' => $module->active_until,
                'requested_active_until' => $module->active_until->copy()->addDays(30),
                'reason' => 'Materi masih dibutuhkan.',
                'status' => 'pending',
            ]);
        }

        $response = $this->actingAs($superadmin)
            ->get(route('superadmin.modules.index', ['tab' => 'extensions']))
            ->assertOk()
            ->assertSee('Perpanjangan')
            ->assertSee('Berakhir dalam 3 hari')
            ->assertDontSee('<h2 class="font-bold text-slate-900">Antrean review</h2>', false);
        $content = $response->getContent();
        $extensions = substr($content, strpos($content, '<h2 class="font-bold text-slate-900">Pengajuan perpanjangan</h2>'));
        $this->assertLessThan(
            strpos($extensions, 'Perpanjangan yang masih lama'),
            strpos($extensions, 'Perpanjangan yang segera berakhir'),
        );
    }

    // PS-27: the SLA warning begins after two weekdays and excludes weekends.
    public function test_review_sla_counts_weekdays_and_marks_near_deadline(): void
    {
        $monday = \Illuminate\Support\Carbon::parse('2026-11-23 09:00:00');
        $service = app(\App\Services\ModuleGovernanceService::class);

        $this->assertFalse($service->isNearSla($monday, $monday->copy()->addDay()));
        $this->assertTrue($service->isNearSla($monday, $monday->copy()->addDays(2)));
        $this->assertFalse(
            $service->isPastSla(\Illuminate\Support\Carbon::parse('2026-11-27 09:00:00'), \Illuminate\Support\Carbon::parse('2026-11-30 09:00:00')),
        );
        $this->assertTrue($service->isPastSla($monday, $monday->copy()->addDays(4)));
    }

    private function submit(User $admin, Module $module): void
    {
        $this->actingAs($admin)->post(route('admin.modules.submit', $module), [
            'copyright_confirmation' => '1',
        ])->assertRedirect();
    }

    private function completeModule(User $admin, array $attributes = []): Module
    {
        Storage::fake('public');
        Storage::disk('public')->put('modules/covers/governance.jpg', 'cover');
        $module = Module::query()->create(array_merge([
            'title' => 'Modul Governance Sinau',
            'description' => str_repeat('Deskripsi modul untuk pembelajaran UMKM. ', 4),
            'learning_objectives' => "Memahami materi dasar\nMenerapkan materi pada usaha",
            'difficulty' => 'Dasar',
            'cover_image' => 'modules/covers/governance.jpg',
            'status' => 'draft',
            'active_from' => today(),
            'active_until' => today()->addDays(30),
            'pre_question_count' => 10,
            'post_question_count' => 10,
            'shuffle_questions' => true,
            'created_by' => $admin->id,
        ], $attributes));

        $reading = '<p>'.str_repeat('materi pembelajaran ', 150).'</p>';
        for ($unitIndex = 1; $unitIndex <= 3; $unitIndex++) {
            $unit = $module->units()->create([
                'title' => "Unit pembelajaran {$unitIndex}",
                'learning_objective' => 'Memahami materi pembelajaran.',
                'video_url' => "https://example.test/video-{$unitIndex}.mp4",
                'duration' => 300,
                'reading_content' => $reading,
                'sequence_order' => $unitIndex,
            ]);

            for ($questionIndex = 1; $questionIndex <= 3; $questionIndex++) {
                $unit->quizzes()->create([
                    'question_text' => "Kuis unit {$unitIndex} soal {$questionIndex}",
                    'options' => ['A' => 'Pilihan satu', 'B' => 'Pilihan dua', 'C' => 'Pilihan tiga'],
                    'correct_key' => 'A',
                    'explanation' => 'Pembahasan kuis.',
                ]);
            }
        }

        foreach (['pre', 'post'] as $type) {
            for ($questionIndex = 1; $questionIndex <= 10; $questionIndex++) {
                $module->testQuestions()->create([
                    'type' => $type,
                    'question_text' => "Soal {$type} nomor {$questionIndex}",
                    'options' => ['A' => 'Pilihan satu', 'B' => 'Pilihan dua', 'C' => 'Pilihan tiga'],
                    'correct_key' => 'A',
                    'explanation' => 'Pembahasan tes.',
                ]);
            }
        }

        return $module;
    }

    private function module(User $admin): Module
    {
        return Module::query()->create([
            'title' => 'Modul Draft',
            'description' => '',
            'status' => 'draft',
            'created_by' => $admin->id,
        ]);
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => Role::Admin->value, 'is_temp_password' => false]);
    }

    private function superadmin(): User
    {
        return User::factory()->create(['role' => Role::Superadmin->value, 'is_temp_password' => false]);
    }
}
