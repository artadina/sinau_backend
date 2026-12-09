<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\Module;
use App\Models\ModuleReview;
use App\Models\User;
use App\Notifications\ModuleGovernanceNotification;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class ContentGovernanceSeeder extends Seeder
{
    // Pool tautan video untuk data demo (domain youtube.com).
    private const VIDEOS = [
        'https://www.youtube.com/watch?v=V63KJKNoA94',
        'https://www.youtube.com/watch?v=6bconOPaQk4',
        'https://www.youtube.com/watch?v=8XbOxMHDfLM',
        'https://www.youtube.com/watch?v=X4oS4SvRlv0',
        'https://www.youtube.com/watch?v=Vh4-7rXuKzY',
        'https://www.youtube.com/watch?v=0cax9xL_JSk',
    ];

    public function run(): void
    {
        $admins = User::query()->where('role', Role::Admin->value)->orderBy('id')->get();
        if ($admins->isEmpty()) {
            throw new \RuntimeException('Seeder membutuhkan minimal satu akun Admin.');
        }
        $superadmins = User::query()->where('role', Role::Superadmin->value)->orderBy('id')->get();
        $approver = $superadmins->first();

        $coverPath = 'modules/covers/governance-demo.png';
        Storage::disk('public')->put(
            $coverPath,
            base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR4nGNgYAAAAAMAASsJTYQAAAAASsJTYQAAAAASsJTYQAAAAASUVORK5CYII='),
        );

        foreach ($this->definitions() as $index => $definition) {
            $admin = $admins[$index % $admins->count()];

            $module = $this->seedModule($definition, $admin, $approver, $coverPath);
            $this->seedUnits($module, $definition, $index);
            $this->seedTestQuestions($module, $definition);
            $this->seedReviews($module, $definition, $admin, $approver);

            if ($definition['status'] === 'submitted') {
                $this->notifySuperadmins($module, $superadmins);
            }
        }
    }

    /**
     * Definisi modul demo. Tanggal dibuat relatif terhadap hari ini
     * agar kelompok antrean (Terlambat / Hari ini / Mendatang) selalu relevan.
     */
    private function definitions(): array
    {
        $today = today();

        return [
            // ===== DRAFT =====
            [
                // Draft lengkap, siap diajukan (Quality Gate lolos).
                'title' => 'Pengantar Pemasaran Digital untuk UMKM',
                'status' => 'draft',
                'description' => 'Modul ini membahas cara memasarkan produk UMKM lewat media sosial dan marketplace, mulai dari memilih kanal sampai membuat konten sederhana.',
                'objectives' => ['Memilih kanal pemasaran yang sesuai', 'Membuat konten promosi sederhana', 'Membaca hasil promosi dasar'],
                'difficulty' => 'Dasar',
                'units' => 3, 'quizzes' => 3, 'bank' => 10,
                'unit_titles' => ['Mengenal pemasaran digital', 'Membuat konten sederhana', 'Mengukur hasil promosi'],
                'label' => 'pemasaran',
                'from' => $today->copy()->addDays(14),
                'until' => $today->copy()->addDays(104),
                'submitted_at' => null,
                'approved_at' => null,
            ],
            [
                // Draft belum lengkap: deskripsi pendek, 1 tujuan, 2 unit, 2 kuis/unit,
                // 5 soal bank, periode hanya 10 hari. Cocok untuk demo Quality Gate yang menolak.
                'title' => 'Dasar Branding dan Identitas Produk',
                'status' => 'draft',
                'description' => 'Pengantar singkat tentang identitas produk.',
                'objectives' => ['Memahami identitas produk'],
                'difficulty' => 'Dasar',
                'units' => 2, 'quizzes' => 2, 'bank' => 5,
                'unit_titles' => ['Apa itu identitas produk', 'Nama, logo, dan warna'],
                'label' => 'branding',
                'from' => $today->copy()->addDays(3),
                'until' => $today->copy()->addDays(13),
                'submitted_at' => null,
                'approved_at' => null,
            ],

            // ===== SUBMITTED (variasi urgensi untuk demo urutan antrean) =====
            [
                // Terlambat: tanggal tayang sudah lewat sebelum disetujui.
                'title' => 'Pengelolaan Stok Barang Sederhana',
                'status' => 'submitted',
                'description' => 'Modul ini membantu pelaku UMKM mencatat barang masuk dan keluar, serta menentukan batas stok minimum agar usaha tidak kehabisan barang.',
                'objectives' => ['Mencatat barang masuk dan keluar', 'Menentukan stok minimum'],
                'difficulty' => 'Dasar',
                'units' => 3, 'quizzes' => 3, 'bank' => 10,
                'unit_titles' => ['Mengapa stok perlu dicatat', 'Mencatat barang masuk dan keluar', 'Menghitung stok minimum'],
                'label' => 'stok',
                'from' => $today->copy()->subDays(2),
                'until' => $today->copy()->addDays(58),
                'submitted_at' => now()->subDays(5),
                'approved_at' => null,
            ],
            [
                // Tayang hari ini.
                'title' => 'Dasar Pencatatan Keuangan UMKM',
                'status' => 'submitted',
                'description' => 'Modul ini mengajarkan cara memisahkan uang pribadi dan usaha, mencatat kas masuk dan keluar, serta menghitung HPP dan laba sederhana.',
                'objectives' => ['Memisahkan keuangan pribadi dan usaha', 'Mencatat kas harian', 'Menghitung HPP dan laba'],
                'difficulty' => 'Dasar',
                'units' => 3, 'quizzes' => 4, 'bank' => 10,
                'unit_titles' => ['Pisahkan uang pribadi dan usaha', 'Mencatat kas masuk dan keluar', 'Menghitung HPP dan laba'],
                'label' => 'keuangan',
                'from' => $today->copy(),
                'until' => $today->copy()->addDays(60),
                'submitted_at' => now()->subDays(2),
                'approved_at' => null,
            ],
            [
                // Tayang besok.
                'title' => 'Strategi Harga dan Promosi Sederhana',
                'status' => 'submitted',
                'description' => 'Modul ini membahas cara menentukan harga jual yang menguntungkan dan memilih bentuk promosi yang murah namun efektif untuk usaha kecil.',
                'objectives' => ['Menentukan harga jual', 'Memilih bentuk promosi yang tepat'],
                'difficulty' => 'Menengah',
                'units' => 4, 'quizzes' => 3, 'bank' => 12,
                'unit_titles' => ['Menentukan harga jual', 'Memilih bentuk promosi', 'Mengevaluasi hasil promosi', 'Menyusun rencana bulanan'],
                'label' => 'harga',
                'from' => $today->copy()->addDay(),
                'until' => $today->copy()->addDays(61),
                'submitted_at' => now()->subDay(),
                'approved_at' => null,
            ],
            [
                // Modul asli seeder: tayang mendatang (+7 hari). Data dipertahankan.
                'title' => 'Contoh Alur Content Governance',
                'status' => 'submitted',
                'description' => str_repeat('Contoh deskripsi modul untuk menguji alur Content Governance. ', 3),
                'objectives' => ['Memahami alur review', 'Menerapkan standar publikasi'],
                'difficulty' => 'Dasar',
                'units' => 3, 'quizzes' => 3, 'bank' => 10,
                'unit_titles' => ['Unit contoh 1', 'Unit contoh 2', 'Unit contoh 3'],
                'label' => 'contoh',
                'use_example_videos' => true,
                'from' => $today->copy()->addDays(7),
                'until' => $today->copy()->addDays(37),
                'submitted_at' => now(),
                'approved_at' => null,
            ],

            // ===== PUBLISHED =====
            [
                // Sedang tayang, periode masih panjang.
                'title' => 'Layanan Pelanggan untuk UMKM',
                'status' => 'published',
                'description' => 'Modul ini membahas cara melayani pelanggan dengan ramah, menangani keluhan, dan membangun pelanggan setia untuk usaha kecil.',
                'objectives' => ['Melayani pelanggan dengan ramah', 'Menangani keluhan dengan tenang', 'Membangun pelanggan setia'],
                'difficulty' => 'Dasar',
                'units' => 3, 'quizzes' => 4, 'bank' => 12,
                'unit_titles' => ['Melayani dengan ramah', 'Menangani keluhan', 'Membangun pelanggan setia'],
                'label' => 'pelanggan',
                'from' => $today->copy()->subDays(30),
                'until' => $today->copy()->addDays(150),
                'submitted_at' => now()->subDays(34),
                'approved_at' => now()->subDays(31),
            ],
            [
                // Sedang tayang, periode hampir habis (10 hari lagi): demo pengingat dan perpanjangan.
                'title' => 'Kemasan dan Label Produk Pangan',
                'status' => 'published',
                'description' => 'Modul ini menjelaskan fungsi kemasan, informasi wajib pada label produk pangan, dan cara menjaga kebersihan kemasan agar produk aman dan menarik.',
                'objectives' => ['Memahami fungsi kemasan', 'Menyusun label produk yang lengkap'],
                'difficulty' => 'Menengah',
                'units' => 3, 'quizzes' => 3, 'bank' => 10,
                'unit_titles' => ['Fungsi kemasan', 'Informasi wajib pada label', 'Menjaga kebersihan kemasan'],
                'label' => 'kemasan',
                'from' => $today->copy()->subDays(80),
                'until' => $today->copy()->addDays(10),
                'submitted_at' => now()->subDays(84),
                'approved_at' => now()->subDays(81),
            ],

            // ===== ARCHIVED =====
            [
                // Diarsipkan otomatis karena periode aktif berakhir.
                'title' => 'Pengelolaan Utang dan Piutang Usaha',
                'status' => 'archived',
                'description' => 'Modul ini membahas cara memahami utang usaha, mencatat piutang pelanggan, dan menyusun jadwal pembayaran agar arus kas tetap sehat.',
                'objectives' => ['Memahami utang usaha', 'Mencatat piutang pelanggan'],
                'difficulty' => 'Menengah',
                'units' => 3, 'quizzes' => 3, 'bank' => 10,
                'unit_titles' => ['Memahami utang usaha', 'Mencatat piutang pelanggan', 'Menyusun jadwal pembayaran'],
                'label' => 'utang',
                'from' => $today->copy()->subDays(200),
                'until' => $today->copy()->subDays(20),
                'submitted_at' => now()->subDays(206),
                'approved_at' => now()->subDays(203),
            ],
            [
                // Diturunkan Superadmin (takedown) sebelum periode berakhir.
                'title' => 'Promosi Lewat Marketplace',
                'status' => 'archived',
                'description' => 'Modul ini membahas cara membuka toko di marketplace, membuat foto dan deskripsi produk yang menarik, serta mengelola pesanan dan ulasan pelanggan.',
                'objectives' => ['Membuka toko di marketplace', 'Membuat deskripsi produk yang menarik'],
                'difficulty' => 'Dasar',
                'units' => 3, 'quizzes' => 3, 'bank' => 10,
                'unit_titles' => ['Membuka toko di marketplace', 'Foto dan deskripsi produk', 'Mengelola pesanan dan ulasan'],
                'label' => 'marketplace',
                'from' => $today->copy()->subDays(60),
                'until' => $today->copy()->addDays(120),
                'submitted_at' => now()->subDays(64),
                'approved_at' => now()->subDays(61),
                'takedown_at' => now()->subDays(15),
            ],
        ];
    }

    private function seedModule(array $definition, User $admin, ?User $approver, string $coverPath): Module
    {
        $attributes = [
            'description' => $definition['description'],
            'learning_objectives' => implode("\n", $definition['objectives']),
            'difficulty' => $definition['difficulty'],
            'cover_image' => $coverPath,
            'status' => $definition['status'],
            'created_by' => $admin->id,
            'pre_question_count' => $definition['bank'],
            'post_question_count' => $definition['bank'],
            'shuffle_questions' => true,
            'active_from' => $definition['from'],
            'active_until' => $definition['until'],
            'submitted_at' => $definition['submitted_at'],
        ];

        // Kolom persetujuan hanya diisi jika ada di skema.
        if ($definition['approved_at'] !== null && $approver !== null) {
            if (Schema::hasColumn('modules', 'approved_by')) {
                $attributes['approved_by'] = $approver->id;
            }
            if (Schema::hasColumn('modules', 'approved_at')) {
                $attributes['approved_at'] = $definition['approved_at'];
            }
        }

        return Module::query()->firstOrCreate(['title' => $definition['title']], $attributes);
    }

    private function seedUnits(Module $module, array $definition, int $moduleIndex): void
    {
        for ($sequence = 1; $sequence <= $definition['units']; $sequence++) {
            $videoUrl = ($definition['use_example_videos'] ?? false)
                ? "https://example.test/video-{$sequence}.mp4"
                : self::VIDEOS[($moduleIndex + $sequence) % count(self::VIDEOS)];

            $unit = $module->units()->firstOrCreate(
                ['sequence_order' => $sequence],
                [
                    'title' => $definition['unit_titles'][$sequence - 1] ?? "Unit {$sequence}",
                    'learning_objective' => 'Memahami praktik usaha.',
                    'video_url' => $videoUrl,
                    'duration' => 240 + ($sequence * 30), // 2-6 menit (PS-09)
                    'reading_content' => '<p>'.str_repeat('materi usaha ', 150).'</p>',
                ],
            );

            for ($number = 1; $number <= $definition['quizzes']; $number++) {
                $unit->quizzes()->firstOrCreate(
                    ['question_text' => "Kuis unit {$sequence} soal {$number}"],
                    [
                        'options' => ['A' => 'Pilihan A', 'B' => 'Pilihan B', 'C' => 'Pilihan C'],
                        'correct_key' => $this->correctKey($number),
                        'explanation' => 'Pembahasan contoh.',
                    ],
                );
            }
        }
    }

    private function seedTestQuestions(Module $module, array $definition): void
    {
        foreach (['pre', 'post'] as $type) {
            for ($number = 1; $number <= $definition['bank']; $number++) {
                $module->testQuestions()->firstOrCreate(
                    ['type' => $type, 'question_text' => "Soal {$type} {$definition['label']} {$number}"],
                    [
                        'options' => ['A' => 'Pilihan A', 'B' => 'Pilihan B', 'C' => 'Pilihan C'],
                        'correct_key' => $this->correctKey($number),
                        'explanation' => 'Pembahasan contoh.',
                    ],
                );
            }
        }
    }

    private function seedReviews(Module $module, array $definition, User $admin, ?User $approver): void
    {
        if ($definition['status'] === 'draft') {
            return;
        }

        $this->review($module, 'submitted', $admin, 'draft', 'submitted',
            ['copyright_confirmation' => true], $definition['submitted_at']);

        if (! $approver) {
            return;
        }

        if (in_array($definition['status'], ['published', 'archived'], true)) {
            $this->review($module, 'approved', $approver, 'submitted', 'published',
                [], $definition['approved_at']);
        }

        if (isset($definition['takedown_at'])) {
            $this->review($module, 'takedown', $approver, 'published', 'archived',
                ['reason' => 'Contoh takedown: materi perlu ditinjau ulang.'], $definition['takedown_at']);
        }
    }

    private function review(Module $module, string $action, User $actor, string $from, string $to, array $metadata, Carbon $at): void
    {
        ModuleReview::query()->firstOrCreate(
            ['module_id' => $module->id, 'action' => $action],
            [
                'actor_id' => $actor->id,
                'status_from' => $from,
                'status_to' => $to,
                'metadata' => $metadata,
                'created_at' => $at,
            ],
        );
    }

    private function notifySuperadmins(Module $module, $superadmins): void
    {
        foreach ($superadmins as $superadmin) {
            $alreadyNotified = $superadmin->notifications()
                ->where('type', ModuleGovernanceNotification::class)
                ->where('data->module_id', $module->id)
                ->exists();
            if (! $alreadyNotified) {
                $superadmin->notify(new ModuleGovernanceNotification(
                    'module_submitted',
                    "Modul '{$module->title}' menunggu review.",
                    $module->id,
                ));
            }
        }
    }

    private function correctKey(int $number): string
    {
        return ['A', 'B', 'C'][($number - 1) % 3];
    }
}