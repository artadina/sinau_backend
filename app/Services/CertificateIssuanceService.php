<?php

namespace App\Services;

use App\Http\Resources\Api\CertificateResource;
use App\Models\Certificate;
use App\Models\Module;
use App\Models\TestAttempt;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CertificateIssuanceService
{
    // FR-L36, AC-63, AC-64: issue certificates only after all active units and a post-test are complete.
    public function issueForCompletedPostAttempt(TestAttempt $attempt): ?array
    {
        if ($attempt->type !== 'post'
            || $attempt->completed_at === null
            || (float) $attempt->score < (float) config('content.passing_grade')) {
            return null;
        }

        return DB::transaction(function () use ($attempt): ?array {
            $user = User::query()->lockForUpdate()->findOrFail($attempt->user_id);
            $module = Module::query()->findOrFail($attempt->module_id);
            $activeUnitIds = Unit::query()
                ->where('module_id', $module->id)
                ->where('is_active', true)
                ->pluck('id');

            if ($activeUnitIds->isEmpty()) {
                return null;
            }

            $completedCount = DB::table('learner_unit_progress')
                ->where('user_id', $user->id)
                ->where('is_completed', true)
                ->whereIn('unit_id', $activeUnitIds)
                ->count();

            if ($completedCount !== $activeUnitIds->count()) {
                return null;
            }

            $moduleCertificate = Certificate::query()->firstOrCreate(
                [
                    'user_id' => $user->id,
                    'module_id' => $module->id,
                    'type' => 'module',
                ],
                [
                    'certificate_number' => $this->certificateNumber(),
                    'verification_code' => bin2hex(random_bytes(16)),
                    'learner_name' => $user->name,
                    'module_title' => $module->title,
                    'issued_at' => $attempt->completed_at,
                ],
            );
            $newModuleCertificate = $moduleCertificate->wasRecentlyCreated
                ? (new CertificateResource($moduleCertificate))->resolve(request())
                : null;

            $threshold = (int) config('certificates.milestone_module_threshold');
            $milestoneCertificate = null;
            if (Certificate::query()
                ->where('user_id', $user->id)
                ->where('type', 'module')
                ->distinct()
                ->count('module_id') >= $threshold) {
                $milestoneCertificate = Certificate::query()->firstOrCreate(
                    ['user_id' => $user->id, 'type' => 'milestone'],
                    [
                        'module_id' => null,
                        'milestone_key' => 1,
                        'certificate_number' => $this->certificateNumber(),
                        'verification_code' => bin2hex(random_bytes(16)),
                        'learner_name' => $user->name,
                        'module_title' => "Sertifikat Penyelesaian {$threshold} Modul",
                        'issued_at' => $attempt->completed_at,
                    ],
                );
            }

            if ($newModuleCertificate === null && ! $milestoneCertificate?->wasRecentlyCreated) {
                return null;
            }

            return [
                'module' => $newModuleCertificate,
                'milestone' => $milestoneCertificate?->wasRecentlyCreated
                    ? (new CertificateResource($milestoneCertificate))->resolve(request())
                    : null,
            ];
        });
    }

    // FR-L36, AC-63: retries of the original post-test retain the original certificate response.
    public function certificatesForOriginalPostAttempt(TestAttempt $attempt): ?array
    {
        if ($attempt->type !== 'post'
            || $attempt->completed_at === null
            || (float) $attempt->score < (float) config('content.passing_grade')) {
            return null;
        }

        $firstCompletedPostId = TestAttempt::query()
            ->where('user_id', $attempt->user_id)
            ->where('module_id', $attempt->module_id)
            ->where('type', 'post')
            ->whereNotNull('completed_at')
            ->where('score', '>=', (float) config('content.passing_grade'))
            ->orderBy('completed_at')
            ->orderBy('id')
            ->value('id');

        if ((int) $firstCompletedPostId !== (int) $attempt->id) {
            return null;
        }

        $moduleCertificate = Certificate::query()
            ->where('user_id', $attempt->user_id)
            ->where('module_id', $attempt->module_id)
            ->where('type', 'module')
            ->first();

        if ($moduleCertificate === null || ! $moduleCertificate->issued_at->equalTo($attempt->completed_at)) {
            return null;
        }

        $milestoneCertificate = Certificate::query()
            ->where('user_id', $attempt->user_id)
            ->where('type', 'milestone')
            ->where('issued_at', $attempt->completed_at)
            ->first();

        return [
            'module' => (new CertificateResource($moduleCertificate))->resolve(request()),
            'milestone' => $milestoneCertificate === null
                ? null
                : (new CertificateResource($milestoneCertificate))->resolve(request()),
        ];
    }

    private function certificateNumber(): string
    {
        return 'SIN-'.now()->format('Y').'-'.Str::upper(Str::random(12));
    }
}
