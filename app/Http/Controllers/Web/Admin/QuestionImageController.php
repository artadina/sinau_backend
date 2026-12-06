<?php

namespace App\Http\Controllers\Web\Admin;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreQuestionImageRequest;
use App\Models\Module;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class QuestionImageController extends Controller
{
    // FR-A05, FR-A11, AC-62: keep question images private and scoped to their module.
    public function store(StoreQuestionImageRequest $request, Module $module): JsonResponse
    {
        $file = $request->file('image');
        $extension = $file->getMimeType() === 'image/png' ? 'png' : 'jpg';
        $filename = Str::uuid().'.'.$extension;
        $path = $file->storeAs("question-images/{$module->id}", $filename, 'local');

        if ($path === false) {
            return response()->json(['message' => 'Gambar belum dapat disimpan. Silakan coba kembali.'], 500);
        }

        return response()->json([
            'url' => route('question-images.show', [$module, $filename], false),
            'alt' => pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME),
        ], 201);
    }

    // FR-A05, FR-A11, AC-62: only the module owner or a Learner viewing published content may fetch images.
    public function show(Request $request, Module $module, string $image): BinaryFileResponse
    {
        abort_unless(preg_match('/^[a-f0-9-]{36}\.(?:jpg|png)$/i', $image), 404);

        $user = $request->user();
        $isAdminOwner = $user->role === Role::Admin->value && $module->created_by === $user->id;
        $isPublishedLearner = $user->role === Role::Learner->value
            && Module::published()->whereKey($module->id)->exists()
            && $this->imageIsReferenced($module, $image);

        abort_unless($isAdminOwner || $isPublishedLearner, 404);

        $path = Storage::disk('local')->path("question-images/{$module->id}/{$image}");
        abort_unless(is_file($path), 404);

        $response = response()->file($path, [
            'Content-Disposition' => 'inline; filename="'.$image.'"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
        $response->setPrivate();
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    // AC-62: prevent Learners from using the image endpoint to enumerate unpublished assets.
    private function imageIsReferenced(Module $module, string $image): bool
    {
        $reference = '/modules/'.$module->id.'/question-images/'.$image;
        $like = '%'.$reference.'%';

        return $module->testQuestions()
            ->where(fn ($query) => $query
                ->where('question_text', 'like', $like)
                ->orWhere('explanation', 'like', $like))
            ->exists()
            || $module->units()->whereHas('quizzes', fn ($query) => $query
                ->where('question_text', 'like', $like)
                ->orWhere('explanation', 'like', $like))
                ->exists();
    }
}
