<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StoreForumReplyRequest;
use App\Http\Requests\Api\StoreForumReportRequest;
use App\Http\Requests\Api\StoreForumTopicRequest;
use App\Http\Resources\Api\ForumPostResource;
use App\Http\Resources\Api\ForumReportResource;
use App\Http\Resources\Api\ForumTopicResource;
use App\Models\ForumPost;
use App\Models\ForumReport;
use App\Models\Module;
use App\Services\ForumReportNotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class LearnerForumController extends Controller
{
    // FR-L31, FR-L34, FR-L38, AC-32, AC-66: paginate readable topics newest first.
    public function index(Request $request, Module $module)
    {
        $topics = ForumPost::query()
            ->with(['author', 'unit'])
            ->withCount('replies')
            ->where('module_id', $module->id)
            ->whereNull('parent_id')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($this->perPage($request))
            ->withQueryString();

        return ForumTopicResource::collection($topics);
    }

    // FR-L34, AC-33: return one topic and ascending, paginated direct replies.
    public function show(Request $request, ForumPost $post): JsonResponse
    {
        abort_unless($post->parent_id === null, 404);
        $post->load(['author', 'unit'])->loadCount('replies');

        $replies = $post->replies()
            ->with(['author', 'unit'])
            ->withCount('replies')
            ->orderBy('created_at')
            ->orderBy('id')
            ->paginate($this->perPage($request))
            ->withQueryString();

        $topic = ForumPostResource::make($post)->resolve($request);
        $topic['replies'] = ForumPostResource::collection($replies)->response()->getData(true);

        return response()->json(['data' => $topic]);
    }

    // FR-L32, AC-33: create a plain-text topic using the authenticated Learner identity.
    public function storeTopic(StoreForumTopicRequest $request, Module $module): JsonResponse
    {
        $topic = ForumPost::query()->create([
            'module_id' => $module->id,
            'unit_id' => $request->validated('unit_id'),
            'user_id' => $request->user()->id,
            'parent_id' => null,
            'content' => $request->validated('content'),
        ]);
        $topic->load(['author', 'unit']);

        return ForumPostResource::make($topic)->response()->setStatusCode(201);
    }

    // FR-L33, AC-33: replies can only attach directly to a top-level topic.
    public function reply(StoreForumReplyRequest $request, ForumPost $post): JsonResponse
    {
        abort_unless($post->parent_id === null, 404);

        $reply = ForumPost::query()->create([
            'module_id' => $post->module_id,
            'unit_id' => null,
            'user_id' => $request->user()->id,
            'parent_id' => $post->id,
            'content' => $request->validated('content'),
        ]);
        $reply->load(['author', 'unit']);

        return ForumPostResource::make($reply)->response()->setStatusCode(201);
    }

    // FR-L35, AC-34, EC-11: report content once, without hiding it from either role.
    public function report(
        StoreForumReportRequest $request,
        ForumPost $post,
        ForumReportNotificationService $notifications,
    ): JsonResponse {
        if ($post->user_id === $request->user()->id) {
            return $this->reportRejected('Anda tidak dapat melaporkan posting milik sendiri.');
        }

        $report = DB::transaction(function () use ($request, $post, $notifications): ?ForumReport {
            ForumPost::query()->whereKey($post->id)->lockForUpdate()->firstOrFail();

            if (ForumReport::query()
                ->where('post_id', $post->id)
                ->where('reported_by', $request->user()->id)
                ->exists()) {
                return null;
            }

            $report = ForumReport::query()->create([
                'post_id' => $post->id,
                'reported_by' => $request->user()->id,
                'reason' => $request->validated('reason'),
                'status' => 'pending',
            ]);

            $notifications->notifyAdmins($report);

            return $report;
        });

        if ($report === null) {
            return $this->reportRejected('Laporan Anda untuk posting ini sudah tercatat.');
        }

        return ForumReportResource::make($report)->response()->setStatusCode(201);
    }

    // FR-L31, FR-L34: keep client-selected pagination within the documented bound.
    private function perPage(Request $request): int
    {
        $values = $request->validate(
            [
                'page' => ['sometimes', 'integer', 'min:1'],
                'per_page' => [
                    'sometimes',
                    'integer',
                    'min:1',
                    'max:'.config('forum.per_page_max'),
                ],
            ],
            [
                'per_page.integer' => 'Jumlah per halaman harus berupa angka.',
                'per_page.min' => 'Jumlah per halaman minimal :min.',
                'per_page.max' => 'Jumlah per halaman maksimal :max.',
                'page.integer' => 'Halaman harus berupa angka.',
                'page.min' => 'Halaman minimal :min.',
            ],
            ['per_page' => 'Jumlah per halaman', 'page' => 'Halaman'],
        );

        return (int) ($values['per_page'] ?? config('forum.per_page_default'));
    }

    // EC-11, FR-L35: return a localized validation-shaped rejection.
    private function reportRejected(string $message): JsonResponse
    {
        return response()->json([
            'message' => $message,
            'errors' => ['post' => [$message]],
        ], 422);
    }
}
