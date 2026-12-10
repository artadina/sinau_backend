<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Module;
use App\Models\TestAttempt;
use App\Models\Unit;
use App\Models\User;
use App\Services\ReadingPdfService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\TestCase;

class LearnerReadingDownloadTest extends TestCase
{
    use RefreshDatabase;

    // FR-L39, AC-68: both PDF endpoints require a completed pre-test and published active module.
    public function test_both_downloads_reject_locked_and_unavailable_modules(): void
    {
        $scenarios = [
            ['module' => [], 'completed' => false, 'code' => 'pretest_required'],
            ['module' => ['status' => 'draft'], 'completed' => true, 'code' => 'module_unavailable'],
            [
                'module' => ['active_from' => today()->addDay()],
                'completed' => true,
                'code' => 'module_unavailable',
            ],
            [
                'module' => ['active_until' => today()->subDay()],
                'completed' => true,
                'code' => 'module_unavailable',
            ],
        ];

        foreach ($scenarios as $scenario) {
            $module = $this->module($scenario['module']);
            $unit = $this->unit($module);

            foreach (['unit', 'module'] as $endpoint) {
                $learner = $this->learner();
                $this->preTest($learner, $module, $scenario['completed']);
                $url = $endpoint === 'unit'
                    ? "/api/units/{$unit->id}/reading.pdf"
                    : "/api/modules/{$module->id}/reading.pdf";

                Auth::forgetGuards();
                $this->withToken($this->token($learner))
                    ->get($url)
                    ->assertForbidden()
                    ->assertJsonPath('code', $scenario['code']);
            }
        }
    }

    // FR-L39, AC-68, AC-69, AC-70: PDFs use active readings, safe names, and the module detail exposes freshness.
    public function test_single_and_combined_downloads_return_safe_pdfs_and_detail_metadata(): void
    {
        Storage::fake('local');
        $learner = $this->learner();
        $module = $this->module(['title' => 'Supply Chain Plan']);
        $later = $this->unit($module, 2, 'UNIT_LATER_SENTINEL');
        $first = $this->unit($module, 1, 'UNIT_FIRST_SENTINEL');
        $inactive = $this->unit($module, 3, 'UNIT_INACTIVE_SENTINEL', active: false);
        $first->update([
            'reading_content' => '<p>UNIT_FIRST_SENTINEL</p>'
                .'<img src="https://remote.invalid/private-image.png">'
                .'<link rel="stylesheet" href="https://remote.invalid/remote.css">',
        ]);
        $this->preTest($learner, $module, true);
        $token = $this->token($learner);

        $this->withToken($token)->getJson("/api/modules/{$module->id}")
            ->assertOk()
            ->assertJsonPath('data.can_download_all', true)
            ->assertJsonPath('data.units.0.can_download', true)
            ->assertJsonPath('data.content_updated_at', null);

        $first->update(['reading_content_updated_at' => Carbon::parse('2026-12-09 10:00:00')]);
        $this->withToken($token)->getJson("/api/modules/{$module->id}")
            ->assertOk()
            ->assertJsonPath('data.content_updated_at', '2026-12-09T10:00:00+00:00');

        $single = $this->withToken($token)->get("/api/units/{$first->id}/reading.pdf")
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertHeader('content-disposition', 'attachment; filename="sinau-supply-chain-plan-unit-unit-materi.pdf"');
        $this->assertStringStartsWith('%PDF-', $single->getContent());
        $this->assertStringNotContainsString('remote.invalid', $single->getContent());
        $this->assertMatchesRegularExpression(
            '/\/Type\s*\/Pages\b.*?\/Count\s+1/s',
            $single->getContent(),
        );

        $combined = $this->withToken($token)->get("/api/modules/{$module->id}/reading.pdf")
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertHeader('content-disposition', 'attachment; filename="sinau-supply-chain-plan-semua-unit.pdf"');
        $pdfBytes = $combined->getContent();
        $this->assertStringStartsWith('%PDF-', $pdfBytes);
        $this->assertStringNotContainsString('remote.invalid', $pdfBytes);
        $this->assertMatchesRegularExpression('/\/Type\s*\/Pages\b.*?\/Count\s+4/s', $pdfBytes);
        $this->assertNotSame($later->id, $first->id);
        $this->assertNotSame($inactive->id, $first->id);
    }

    // FR-L39, AC-69: combined PDFs receive only active readings in sequence order.
    public function test_combined_download_renders_active_units_in_sequence_order(): void
    {
        $learner = $this->learner();
        $module = $this->module();
        $later = $this->unit($module, 2, 'Materi urutan kedua.');
        $first = $this->unit($module, 1, 'Materi urutan pertama.');
        $this->unit($module, 3, 'Materi nonaktif.', active: false);
        $this->preTest($learner, $module, true);

        $renderer = Mockery::mock(ReadingPdfService::class);
        $renderer->shouldReceive('render')
            ->once()
            ->withArgs(fn (Module $resolvedModule, $units, bool $combined): bool => $resolvedModule->is($module)
                && $units->pluck('id')->all() === [$first->id, $later->id]
                && $combined)
            ->andReturn('%PDF-test');
        $this->app->instance(ReadingPdfService::class, $renderer);

        $this->withToken($this->token($learner))
            ->get("/api/modules/{$module->id}/reading.pdf")
            ->assertOk()
            ->assertContent('%PDF-test');
    }

    // FR-L39, AC-70: module detail flags change only after the caller completes the pre-test.
    public function test_detail_download_flags_follow_pretest_completion(): void
    {
        $learner = $this->learner();
        $module = $this->module();
        $this->unit($module);
        $token = $this->token($learner);

        $this->withToken($token)->getJson("/api/modules/{$module->id}")
            ->assertOk()
            ->assertJsonPath('data.can_download_all', false)
            ->assertJsonPath('data.units.0.can_download', false)
            ->assertJsonPath('data.content_updated_at', null);

        $this->preTest($learner, $module, true);
        $this->withToken($token)->getJson("/api/modules/{$module->id}")
            ->assertOk()
            ->assertJsonPath('data.can_download_all', true)
            ->assertJsonPath('data.units.0.can_download', true);
    }

    // FR-L39, AC-68: unauthenticated, non-Learner, and inactive-unit downloads are rejected server-side.
    public function test_download_routes_reject_invalid_roles_and_inactive_units(): void
    {
        $module = $this->module();
        $inactive = $this->unit($module, 1, active: false);
        $admin = User::factory()->create(['role' => Role::Admin->value]);

        $this->getJson("/api/units/{$inactive->id}/reading.pdf")
            ->assertUnauthorized()
            ->assertJsonPath('message', 'Sesi login Anda sudah berakhir. Silakan login kembali.');
        Auth::forgetGuards();
        $this->withToken($this->token($admin))
            ->getJson("/api/modules/{$module->id}/reading.pdf")
            ->assertForbidden();

        $learner = $this->learner();
        $this->preTest($learner, $module, true);
        Auth::forgetGuards();
        $this->withToken($this->token($learner))
            ->getJson("/api/units/{$inactive->id}/reading.pdf")
            ->assertForbidden()
            ->assertJsonPath('code', 'unit_inactive');
    }

    // FR-L39, AC-69: oversized combined documents fail with an explicit bounded-render response.
    public function test_oversized_pdf_returns_a_clear_error_instead_of_rendering_unbounded_content(): void
    {
        config(['reading_downloads.max_document_characters' => 1]);
        $learner = $this->learner();
        $module = $this->module();
        $this->unit($module, 1, 'Bacaan yang melebihi batas konfigurasi.');
        $this->preTest($learner, $module, true);

        $this->withToken($this->token($learner))
            ->getJson("/api/modules/{$module->id}/reading.pdf")
            ->assertStatus(413)
            ->assertJsonPath('code', 'pdf_too_large')
            ->assertJsonPath('message', 'Materi terlalu besar untuk dibuat menjadi PDF. Kurangi ukuran bacaan atau jumlah unit.');
    }

    // FR-L39, AC-69: unit and combined downloads enforce their configured per-user limits.
    public function test_download_endpoints_apply_configured_throttles(): void
    {
        $learner = $this->learner();
        $module = $this->module();
        $unit = $this->unit($module);
        $this->preTest($learner, $module, true);
        $token = $this->token($learner);

        for ($count = 0; $count < 5; $count++) {
            $this->withToken($token)->get("/api/units/{$unit->id}/reading.pdf")->assertOk();
        }
        $this->withToken($token)
            ->getJson("/api/units/{$unit->id}/reading.pdf")
            ->assertTooManyRequests()
            ->assertJsonPath('message', 'Terlalu banyak mengunduh bacaan unit. Silakan coba lagi beberapa saat.');

        for ($count = 0; $count < 2; $count++) {
            $this->withToken($token)->get("/api/modules/{$module->id}/reading.pdf")->assertOk();
        }
        $this->withToken($token)
            ->getJson("/api/modules/{$module->id}/reading.pdf")
            ->assertTooManyRequests()
            ->assertJsonPath('message', 'Terlalu banyak mengunduh bacaan modul. Silakan coba lagi beberapa saat.');
    }

    // FR-L39, AC-69: a renderer unable to set a bounded execution limit returns an explicit service error.
    public function test_unavailable_render_time_limit_returns_an_explicit_error(): void
    {
        config(['reading_downloads.max_execution_seconds' => 0]);
        $learner = $this->learner();
        $module = $this->module();
        $unit = $this->unit($module);
        $this->preTest($learner, $module, true);

        $this->withToken($this->token($learner))
            ->getJson("/api/units/{$unit->id}/reading.pdf")
            ->assertStatus(503)
            ->assertJsonPath('code', 'pdf_generation_unavailable')
            ->assertJsonPath('message', 'Unduhan PDF sedang tidak tersedia. Silakan coba lagi.');
    }

    private function learner(): User
    {
        return User::factory()->create([
            'role' => Role::Learner->value,
            'consent_given' => true,
            'consent_at' => now(),
        ]);
    }

    private function module(array $attributes = []): Module
    {
        $admin = User::factory()->create([
            'role' => Role::Admin->value,
            'is_temp_password' => false,
        ]);

        return Module::query()->create(array_merge([
            'title' => 'Modul Bacaan',
            'description' => 'Modul unduh bacaan.',
            'status' => 'published',
            'created_by' => $admin->id,
            'active_from' => today()->subDay(),
            'active_until' => today()->addDays(30),
        ], $attributes));
    }

    private function unit(
        Module $module,
        int $sequence = 1,
        string $content = 'Bacaan unit.',
        bool $active = true,
    ): Unit {
        return $module->units()->create([
            'title' => 'Unit Materi',
            'learning_objective' => 'Tujuan belajar.',
            'video_url' => 'https://example.test/video.mp4',
            'duration' => 300,
            'reading_content' => '<p>'.$content.'</p>',
            'sequence_order' => $sequence,
            'is_active' => $active,
        ]);
    }

    private function preTest(User $learner, Module $module, bool $completed): TestAttempt
    {
        return TestAttempt::query()->create([
            'user_id' => $learner->id,
            'module_id' => $module->id,
            'type' => 'pre',
            'score' => 0,
            'completed_at' => $completed ? now() : null,
        ]);
    }

    private function token(User $user): string
    {
        return $user->createToken('reading-download-test')->plainTextToken;
    }
}
