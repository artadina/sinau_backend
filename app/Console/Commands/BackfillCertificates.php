<?php

namespace App\Console\Commands;

use App\Models\TestAttempt;
use App\Services\CertificateIssuanceService;
use Illuminate\Console\Command;

class BackfillCertificates extends Command
{
    protected $signature = 'certificates:backfill';

    protected $description = 'Terbitkan sertifikat untuk Learner yang telah memenuhi syarat.';

    // FR-L36, AC-64: process completed post-tests in chronological order and remain idempotent.
    public function handle(CertificateIssuanceService $certificates): int
    {
        $issued = 0;
        TestAttempt::query()
            ->where('type', 'post')
            ->whereNotNull('completed_at')
            ->orderBy('completed_at')
            ->orderBy('id')
            ->chunkById(100, function ($attempts) use ($certificates, &$issued): void {
                foreach ($attempts as $attempt) {
                    $result = $certificates->issueForCompletedPostAttempt($attempt);
                    $issued += (int) (($result['module'] ?? null) !== null);
                    $issued += (int) (($result['milestone'] ?? null) !== null);
                }
            });

        $this->info("Backfill selesai. {$issued} sertifikat baru diterbitkan.");

        return self::SUCCESS;
    }
}
