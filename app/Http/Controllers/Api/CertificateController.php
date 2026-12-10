<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\VerifyCertificateRequest;
use App\Http\Resources\Api\CertificateResource;
use App\Models\Certificate;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class CertificateController extends Controller
{
    // FR-L36, AC-63: list only certificates issued to the token owner.
    public function index(Request $request): AnonymousResourceCollection
    {
        return CertificateResource::collection(
            Certificate::query()
                ->where('user_id', $request->user()->id)
                ->orderByDesc('issued_at')
                ->orderByDesc('id')
                ->get(),
        );
    }

    // FR-L36, AC-63: deny access to another Learner's certificate without revealing its existence.
    public function show(Request $request, Certificate $certificate): CertificateResource
    {
        abort_unless((int) $certificate->user_id === (int) $request->user()->id, 404);

        return new CertificateResource($certificate);
    }

    // FR-L36, AC-63: render from certificate snapshots without remote resources or score data.
    public function download(Request $request, Certificate $certificate): Response
    {
        abort_unless((int) $certificate->user_id === (int) $request->user()->id, 404);

        return Pdf::loadView('certificates.pdf', ['certificate' => $certificate])
            ->setPaper('a4', 'landscape')
            ->setOption([
                'isRemoteEnabled' => false,
                'isPhpEnabled' => false,
                'isJavascriptEnabled' => false,
            ])
            ->download('sertifikat-'.$certificate->certificate_number.'.pdf');
    }

    // FR-L36, AC-63: public verification reveals only the learner name, title, and issue date.
    public function verify(VerifyCertificateRequest $request): JsonResponse
    {
        $certificate = Certificate::query()
            ->where('certificate_number', $request->validated('certificate_number'))
            ->where('verification_code', $request->validated('verification_code'))
            ->first();

        if ($certificate === null) {
            return response()->json([
                'message' => 'Sertifikat tidak ditemukan atau kode verifikasi tidak sesuai.',
            ], 404);
        }

        return response()->json(['data' => [
            'learner_name' => $certificate->learner_name,
            'module_title' => $certificate->module_title,
            'issued_at' => $certificate->issued_at->toIso8601String(),
        ]]);
    }
}
