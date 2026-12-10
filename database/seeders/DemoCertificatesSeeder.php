<?php

namespace Database\Seeders;

use App\Models\TestAttempt;
use App\Services\CertificateIssuanceService;
use Illuminate\Database\Seeder;
use RuntimeException;

class DemoCertificatesSeeder extends Seeder
{
    // FR-L36, AC-63: add sample certificates from already eligible demo learning records.
    public function run(CertificateIssuanceService $certificates): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('Data sertifikat demo tidak boleh dibuat di production.');
        }

        TestAttempt::query()
            ->where('type', 'post')
            ->whereNotNull('completed_at')
            ->orderBy('completed_at')
            ->orderBy('id')
            ->get()
            ->each(fn (TestAttempt $attempt) => $certificates->issueForCompletedPostAttempt($attempt));
    }
}
