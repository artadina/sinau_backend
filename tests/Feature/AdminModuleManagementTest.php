<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Module;
use App\Models\TestAttempt;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminModuleManagementTest extends TestCase
{
    use RefreshDatabase;

    // FR-A02, AB-12: every Admin sees shared modules, including those created by another Admin.
    public function test_admin_can_see_modules_created_by_other_admins(): void
    {
        $admin = $this->admin();
        $otherAdmin = $this->admin();
        $module = $this->module($otherAdmin);

        $this->actingAs($admin)
            ->get(route('admin.modules.index'))
            ->assertOk()
            ->assertSee($module->title);
    }

    // FR-A02, AC-71, AC-73: module list shares dashboard filters and popularity counts.
    public function test_admin_can_filter_module_list_by_owner_name_and_completed_test_count(): void
    {
        $admin = $this->admin();
        $otherAdmin = $this->admin();
        $learner = User::factory()->create(['role' => Role::Learner->value]);
        $ownModule = $this->module($admin, [
            'title' => 'Branding Lokal',
            'status' => 'published',
            'active_from' => now()->subDays(10)->toDateString(),
            'active_until' => now()->addDays(10)->toDateString(),
        ]);
        $popularOtherModule = $this->module($otherAdmin, ['title' => 'Branding Digital', 'status' => 'submitted']);
        $quietOtherModule = $this->module($otherAdmin, [
            'title' => 'Pencatatan Usaha',
            'status' => 'archived',
            'active_from' => now()->subDays(30)->toDateString(),
            'active_until' => now()->subDay()->toDateString(),
        ]);

        foreach ([
            [$ownModule, 'pre', now()],
            [$popularOtherModule, 'pre', now()],
            [$popularOtherModule, 'post', now()],
            [$popularOtherModule, 'pre', now()],
            [$popularOtherModule, 'post', null],
        ] as [$module, $type, $completedAt]) {
            TestAttempt::query()->create([
                'user_id' => $learner->id,
                'module_id' => $module->id,
                'type' => $type,
                'score' => 75,
                'completed_at' => $completedAt,
            ]);
        }

        $this->actingAs($admin)
            ->get(route('admin.modules.index', ['owner' => 'mine']))
            ->assertOk()
            ->assertSee('Cari nama modul')
            ->assertSee('Filter')
            ->assertSee('Status modul')
            ->assertSee('Branding Lokal')
            ->assertDontSee('Branding Digital')
            ->assertDontSee('Pencatatan Usaha');

        $this->get(route('admin.modules.index', ['owner' => 'others', 'search' => 'Branding']))
            ->assertOk()
            ->assertSee('Branding Digital')
            ->assertDontSee('Branding Lokal')
            ->assertDontSee('Pencatatan Usaha');

        $this->get(route('admin.modules.index', ['status' => 'submitted']))
            ->assertOk()
            ->assertSee('Branding Digital')
            ->assertDontSee('Branding Lokal')
            ->assertDontSee('Pencatatan Usaha');

        $this->get(route('admin.modules.index', ['owner' => 'others', 'status' => 'archived']))
            ->assertOk()
            ->assertSee('Pencatatan Usaha')
            ->assertDontSee('Branding Lokal')
            ->assertDontSee('Branding Digital');

        $this->get(route('admin.modules.index', ['active_period' => 'active']))
            ->assertOk()
            ->assertSee('Periode aktif')
            ->assertSee('Branding Lokal')
            ->assertDontSee('Branding Digital')
            ->assertDontSee('Pencatatan Usaha');

        $this->get(route('admin.modules.index', ['active_period' => 'ended']))
            ->assertOk()
            ->assertSee('Pencatatan Usaha')
            ->assertSee('Berakhir')
            ->assertDontSee('Branding Lokal')
            ->assertDontSee('Branding Digital');

        $this->get(route('admin.modules.index', [
            'owner' => 'others',
            'popularity' => 'most',
            'status' => 'submitted',
            'search' => 'Branding',
        ]))
            ->assertOk()
            ->assertSee('Branding Digital')
            ->assertDontSee('Branding Lokal')
            ->assertDontSee('Pencatatan Usaha');

        $this->get(route('admin.modules.index'))
            ->assertOk()
            ->assertSeeInOrder(['Pencatatan Usaha', 'Branding Digital', 'Branding Lokal']);

        $this->get(route('admin.modules.index', ['popularity' => 'most']))
            ->assertOk()
            ->assertSeeInOrder(['Branding Digital', 'Branding Lokal', 'Pencatatan Usaha'])
            ->assertSee('Tes selesai: 3')
            ->assertSee('Tes selesai: 1')
            ->assertSee('Tes selesai: 0');

        $this->get(route('admin.modules.index', ['popularity' => 'least']))
            ->assertOk()
            ->assertSeeInOrder(['Pencatatan Usaha', 'Branding Lokal', 'Branding Digital']);

        $this->assertSame(404, $this->get(route('admin.modules.show', $popularOtherModule))->getStatusCode());
    }

    // FR-A02, AC-42: cover URLs use the active request host and forms identify required fields.
    public function test_module_cover_and_field_labels_use_the_current_request(): void
    {
        $admin = $this->admin();
        $module = $this->module($admin, [
            'cover_image' => 'modules/covers/cover.jpg',
        ]);
        $coverUrl = 'http://127.0.0.1:8000/storage/modules/covers/cover.jpg';

        $this->actingAs($admin)
            ->get('http://127.0.0.1:8000/admin/modules')
            ->assertOk()
            ->assertSee($coverUrl, false);

        $this->get("http://127.0.0.1:8000/admin/modules/{$module->id}/edit")
            ->assertOk()
            ->assertSee($coverUrl, false)
            ->assertSee('Judul modul')
            ->assertSee('Opsional')
            ->assertSee('Tingkat kesulitan')
            ->assertDontSee('Kategori/topik')
            ->assertDontSee('Target peserta')
            ->assertSee('text-rose-600', false);
    }

    // FR-A02: retired module metadata columns are removed and legacy request fields are ignored.
    public function test_module_category_and_target_audience_are_removed(): void
    {
        $admin = $this->admin();

        $this->assertFalse(Schema::hasColumn('modules', 'category'));
        $this->assertFalse(Schema::hasColumn('modules', 'target_audience'));

        $this->actingAs($admin)
            ->post(route('admin.modules.store'), [
                'title' => 'Modul tanpa metadata lama',
                'category' => 'Kategori lama',
                'target_audience' => 'Target lama',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('modules', ['title' => 'Modul tanpa metadata lama']);
    }

    // FR-A02, PS-21: approved modules show Indonesian dates and their effective period state.
    public function test_module_list_and_detail_show_approved_active_periods(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-06 12:00:00'));
        $admin = $this->admin();
        $scheduled = $this->module($admin, [
            'status' => 'approved',
            'active_from' => '2026-12-06',
            'active_until' => '2027-03-06',
        ]);
        $active = $this->module($admin, [
            'status' => 'published',
            'active_from' => '2026-12-05',
            'active_until' => '2027-01-20',
        ]);
        $archived = $this->module($admin, [
            'status' => 'archived',
            'active_from' => '2026-12-06',
            'active_until' => '2027-03-06',
        ]);
        $expired = $this->module($admin, [
            'status' => 'published',
            'active_from' => '2026-11-01',
            'active_until' => '2026-12-05',
        ]);
        $draft = $this->module($admin, ['status' => 'draft']);
        $active->extensionRequests()->create([
            'requested_by' => $admin->id,
            'previous_active_until' => '2027-01-20',
            'requested_active_until' => '2027-02-20',
            'reason' => 'Masa tayang perlu diperpanjang.',
        ]);

        $listResponse = $this->actingAs($admin)
            ->get(route('admin.modules.index'))
            ->assertOk()
            ->assertSee('Periode aktif')
            ->assertSee('6 Des 2026 - 6 Mar 2027')
            ->assertSee('Terjadwal')
            ->assertSee('Aktif')
            ->assertSee('Berakhir')
            ->assertSee('Perpanjangan diajukan');
        $this->assertMatchesRegularExpression('/<td[^>]*>\\s*-\\s*<\\/td>/', $listResponse->getContent());
        $this->assertStringContainsString('5 Des 2026 - 20 Jan 2027', $listResponse->getContent());

        $this->get(route('admin.modules.show', $scheduled))
            ->assertOk()
            ->assertSee('6 Des 2026 - 6 Mar 2027')
            ->assertSee('Terjadwal');
        $this->assertNull($draft->activePeriodLabel());
        $this->assertSame('Berakhir', $expired->activePeriodStatus());
    }

    // PS-04: rollback restores the removed nullable metadata columns and reapplying removes them.
    public function test_module_metadata_migration_is_reversible(): void
    {
        $migration = require database_path('migrations/2026_12_06_000001_remove_module_category_and_target_audience.php');
        $migration->down();

        $this->assertTrue(Schema::hasColumn('modules', 'category'));
        $this->assertTrue(Schema::hasColumn('modules', 'target_audience'));

        $migration->up();

        $this->assertFalse(Schema::hasColumn('modules', 'category'));
        $this->assertFalse(Schema::hasColumn('modules', 'target_audience'));
    }

    // FR-A02, AC-42: module form validation returns field-specific Indonesian errors.
    public function test_module_title_is_required_with_an_indonesian_message(): void
    {
        $this->actingAs($this->admin())
            ->post(route('admin.modules.store'), ['title' => ''])
            ->assertSessionHasErrors(['title' => 'Judul modul wajib diisi.']);
    }

    // FR-A02: Admin can update and delete a module that has no protected history.
    public function test_admin_can_update_and_delete_module_without_test_history(): void
    {
        $admin = $this->admin();
        $module = $this->module($admin);

        $this->actingAs($admin)->get(route('admin.modules.create'))->assertOk();
        $this->get(route('admin.modules.edit', $module))->assertOk();

        $this->put(route('admin.modules.update', $module), [
            'title' => 'Modul yang diperbarui',
            'description' => 'Deskripsi singkat.',
            'learning_objectives' => 'Tujuan belajar modul.',
        ])
            ->assertRedirect(route('admin.modules.show', $module))
            ->assertSessionHas('status', 'Modul berhasil diperbarui.');

        $this->assertDatabaseHas('modules', [
            'id' => $module->id,
            'title' => 'Modul yang diperbarui',
            'description' => 'Deskripsi singkat.',
        ]);

        $this->delete(route('admin.modules.destroy', $module))
            ->assertRedirect(route('admin.modules.index'))
            ->assertSessionHas('status', 'Modul berhasil dihapus.');

        $this->assertDatabaseMissing('modules', ['id' => $module->id]);
    }

    // FR-A03, FR-A04: unit validation, reordering, and learner-style preview are available.
    public function test_admin_can_manage_ordered_units_and_preview_reading_content(): void
    {
        $admin = $this->admin();
        $module = $this->module($admin);

        $this->actingAs($admin)
            ->post(route('admin.modules.units.store', $module), [
                'title' => 'Unit pertama',
                'learning_objective' => 'Memahami materi dasar.',
                'video_url' => 'https://example.test/first.mp4',
                'duration_minutes' => 1,
                'reading_content' => 'Bacaan pratinjau.',
                'sequence_order' => 1,
            ])
            ->assertRedirect(route('admin.modules.units.index', $module));

        $firstUnit = $module->units()->firstOrFail();
        $secondUnit = Unit::query()->create([
            'module_id' => $module->id,
            'title' => 'Unit kedua',
            'learning_objective' => 'Memahami materi lanjutan.',
            'video_url' => 'https://example.test/second.mp4',
            'duration' => 90,
            'reading_content' => 'Bacaan pratinjau.',
            'sequence_order' => 2,
        ]);

        $this->patch(route('admin.modules.units.move', [$module, $secondUnit, 'up']))
            ->assertRedirect(route('admin.modules.units.index', $module));

        $this->assertSame(1, $secondUnit->fresh()->sequence_order);
        $this->assertSame(2, $firstUnit->fresh()->sequence_order);

        $this->get(route('admin.units.preview', $secondUnit))
            ->assertOk()
            ->assertSee('Bacaan pratinjau.');
    }

    // FR-A03, AC-42: unit forms mark mandatory and optional fields.
    public function test_unit_form_identifies_required_and_optional_fields(): void
    {
        $admin = $this->admin();
        $module = $this->module($admin);

        $this->actingAs($admin)
            ->get(route('admin.modules.units.create', $module))
            ->assertOk()
            ->assertSee('Judul unit')
            ->assertSee('Tujuan belajar (satu kalimat)')
            ->assertSee('Tautan video')
            ->assertSee('Durasi (menit)')
            ->assertSee('Urutan unit')
            ->assertSee('Opsional')
            ->assertSee('text-rose-600', false);
    }

    // FR-A03: Admin may omit duration or enter it in minutes while storage remains seconds.
    public function test_unit_duration_is_optional_and_converted_from_minutes_to_seconds(): void
    {
        $admin = $this->admin();
        $module = $this->module($admin);

        $this->actingAs($admin)
            ->post(route('admin.modules.units.store', $module), [
                'title' => 'Unit dengan durasi',
                'learning_objective' => 'Memahami durasi unit.',
                'video_url' => 'https://example.test/video.mp4',
                'duration_minutes' => '8.78',
                'sequence_order' => 1,
            ])
            ->assertRedirect(route('admin.modules.units.index', $module));

        $unit = $module->units()->firstOrFail();
        $this->assertSame(527, $unit->duration);
        $this->assertSame('8,78 menit', $unit->duration_label);

        $this->post(route('admin.modules.units.store', $module), [
            'title' => 'Unit tanpa durasi',
            'learning_objective' => 'Memahami unit tanpa durasi.',
            'video_url' => 'https://example.test/second.mp4',
            'sequence_order' => 2,
        ])
            ->assertRedirect(route('admin.modules.units.index', $module));

        $unitWithoutDuration = $module->units()->where('sequence_order', 2)->firstOrFail();
        $this->assertNull($unitWithoutDuration->duration);
        $this->get(route('admin.units.preview', $unitWithoutDuration))
            ->assertOk()
            ->assertDontSee('Tidak dicantumkan')
            ->assertDontSee('0 menit');

        $this->get(route('admin.modules.units.index', $module))
            ->assertOk()
            ->assertSee('8,78 menit')
            ->assertSee('Tidak dicantumkan');

        $this->get(route('admin.modules.units.edit', [$module, $unit]))
            ->assertOk()
            ->assertSee('value="8.78"', false)
            ->assertSee('Durasi (menit)')
            ->assertSee('Opsional');
    }

    // FR-A03: Admin can update and delete a unit without quiz history.
    public function test_admin_can_update_and_delete_unit_without_quiz_history(): void
    {
        $admin = $this->admin();
        $module = $this->module($admin);
        $unit = $module->units()->create([
            'title' => 'Unit awal',
            'learning_objective' => 'Memahami materi awal.',
            'video_url' => 'https://example.test/initial.mp4',
            'duration' => 60,
            'reading_content' => '',
            'sequence_order' => 1,
        ]);

        $this->actingAs($admin)->get(route('admin.modules.units.create', $module))->assertOk();
        $this->get(route('admin.modules.units.edit', [$module, $unit]))->assertOk();

        $this->put(route('admin.modules.units.update', [$module, $unit]), [
            'title' => 'Unit diperbarui',
            'learning_objective' => 'Memahami materi terbaru.',
            'video_url' => 'https://example.test/updated.mp4',
            'duration_minutes' => 1.5,
            'reading_content' => 'Bacaan terbaru.',
            'sequence_order' => 1,
        ])
            ->assertRedirect(route('admin.modules.units.index', $module));

        $this->assertDatabaseHas('units', [
            'id' => $unit->id,
            'title' => 'Unit diperbarui',
            'reading_content' => '<p>Bacaan terbaru.</p>',
            'duration' => 90,
        ]);

        $this->delete(route('admin.modules.units.destroy', [$module, $unit]))
            ->assertRedirect(route('admin.modules.units.index', $module))
            ->assertSessionHas('status', 'Unit berhasil dihapus.');

        $this->assertDatabaseMissing('units', ['id' => $unit->id]);
    }

    // FR-A03: quiz history prevents physical unit deletion.
    public function test_unit_with_quiz_history_cannot_be_deleted(): void
    {
        $admin = $this->admin();
        $learner = User::factory()->create(['role' => Role::Learner->value]);
        $module = $this->module($admin);
        $unit = $module->units()->create([
            'title' => 'Unit berriwayat',
            'learning_objective' => 'Memahami materi unit.',
            'video_url' => 'https://example.test/video.mp4',
            'duration' => 60,
            'reading_content' => '',
            'sequence_order' => 1,
        ]);
        DB::table('unit_quiz_attempts')->insert([
            'user_id' => $learner->id,
            'unit_id' => $unit->id,
            'score' => 80,
            'completed_at' => now(),
        ]);

        $this->actingAs($admin)
            ->delete(route('admin.modules.units.destroy', [$module, $unit]))
            ->assertRedirect(route('admin.modules.units.index', $module))
            ->assertSessionHas('error', 'Unit tidak dapat dihapus karena sudah memiliki riwayat kuis.');

        $this->assertDatabaseHas('units', ['id' => $unit->id]);
    }

    // FR-A03, AC-42: required unit fields are validated on the server.
    public function test_unit_learning_objective_is_required_with_an_indonesian_message(): void
    {
        $admin = $this->admin();
        $module = $this->module($admin);

        $this->actingAs($admin)
            ->post(route('admin.modules.units.store', $module), [
                'title' => 'Unit materi',
                'video_url' => 'https://example.test/video.mp4',
                'duration' => 30,
                'sequence_order' => 1,
            ])
            ->assertSessionHasErrors(['learning_objective' => 'Tujuan belajar wajib diisi.']);
    }

    // PS-21: Learner-facing queries require a published module inside its active dates.
    public function test_published_scope_requires_status_and_current_active_period(): void
    {
        $admin = $this->admin();
        $draft = $this->module($admin, ['status' => 'draft']);
        $published = $this->module($admin, [
            'status' => 'published',
            'active_from' => today()->subDays(1),
            'active_until' => today()->addDays(30),
        ]);
        $expired = $this->module($admin, [
            'status' => 'published',
            'active_from' => today()->subDays(40),
            'active_until' => today()->subDay(),
        ]);

        $this->assertSame(
            [$published->id],
            Module::published()->pluck('id')->all(),
        );
        $this->assertDatabaseHas('modules', ['id' => $draft->id, 'status' => 'draft']);
        $this->assertDatabaseHas('modules', ['id' => $expired->id, 'status' => 'published']);
    }

    // PS-21: Admin cannot directly publish or unpublish a module outside the review flow.
    public function test_admin_cannot_change_publication_status_directly(): void
    {
        $admin = $this->admin();
        $module = $this->module($admin);
        $this->actingAs($admin)
            ->put("/admin/modules/{$module->id}/status", ['status' => 'published'])
            ->assertNotFound();

        $this->assertDatabaseHas('modules', ['id' => $module->id, 'status' => 'draft']);
    }

    // FR-A02, EC-22: test history blocks deletion and recommends draft status.
    public function test_module_with_test_history_cannot_be_deleted(): void
    {
        $admin = $this->admin();
        $learner = User::factory()->create(['role' => Role::Learner->value]);
        $module = $this->module($admin);
        DB::table('test_attempts')->insert([
            'user_id' => $learner->id,
            'module_id' => $module->id,
            'type' => 'pre',
            'score' => 50,
            'completed_at' => now(),
        ]);

        $this->actingAs($admin)
            ->delete(route('admin.modules.destroy', $module))
            ->assertRedirect(route('admin.modules.index'))
            ->assertSessionHas('error', 'Modul tidak dapat dihapus karena sudah memiliki riwayat tes. Modul dapat dikembalikan ke draft agar tidak tampil kepada Learner.');

        $this->assertDatabaseHas('modules', ['id' => $module->id]);
        $this->assertDatabaseHas('test_attempts', ['module_id' => $module->id]);
    }

    // FR-S05, AB-13: Learner and Superadmin cannot access Admin module routes.
    public function test_only_admin_can_access_module_routes(): void
    {
        foreach ([Role::Learner, Role::Superadmin] as $role) {
            $user = User::factory()->create(['role' => $role->value]);

            $this->actingAs($user)
                ->get(route('admin.modules.index'))
                ->assertForbidden();
        }
    }

    // FR-A02: module cover images use the public disk.
    public function test_admin_can_store_a_module_cover_image(): void
    {
        Storage::fake('public');
        $admin = $this->admin();

        $this->actingAs($admin)
            ->post(route('admin.modules.store'), [
                'title' => 'Modul sampul',
                'cover_image' => UploadedFile::fake()->createWithContent(
                    'cover.png',
                    base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR4nGNgYAAAAAMAASsJTYQAAAAASsJTYQAAAAASUVORK5CYII='),
                ),
            ])
            ->assertRedirect();

        $module = Module::query()->where('title', 'Modul sampul')->firstOrFail();
        Storage::disk('public')->assertExists($module->cover_image);
    }

    private function admin(): User
    {
        return User::factory()->create([
            'role' => Role::Admin->value,
            'is_temp_password' => false,
        ]);
    }

    private function module(User $creator, array $attributes = []): Module
    {
        return Module::query()->create(array_merge([
            'title' => 'Modul Sinau',
            'description' => '',
            'learning_objectives' => null,
            'status' => 'draft',
            'created_by' => $creator->id,
        ], $attributes));
    }
}
