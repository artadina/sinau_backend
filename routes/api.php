<?php

use App\Enums\Role;
use App\Http\Controllers\Api\AccountController;
use App\Http\Controllers\Api\CertificateController;
use App\Http\Controllers\Api\LearnerEvaluationController;
use App\Http\Controllers\Api\LearnerForumController;
use App\Http\Controllers\Api\LearnerHistoryController;
use App\Http\Controllers\Api\LearnerMaterialController;
use App\Http\Controllers\Api\LearnerReadingDownloadController;
use App\Http\Controllers\Web\Admin\UnitMaterialImageController;
use Illuminate\Support\Facades\Route;

// FR-L01–FR-L06, FR-S01: learner account API only; role comes from the backend.
Route::post('/register', [AccountController::class, 'register'])
    ->middleware('throttle:api-register')
    ->name('api.register');
Route::post('/login', [AccountController::class, 'login'])
    ->middleware('throttle:api-login')
    ->name('api.login');
Route::post('/forgot-password', [AccountController::class, 'forgotPassword'])
    ->middleware('throttle:api-forgot-password')
    ->name('api.password.email');

// FR-L36, AC-63: public verification is rate-limited and reveals no test results.
Route::post('/certificates/verify', [CertificateController::class, 'verify'])
    ->middleware('throttle:api-certificate-verify')
    ->name('api.certificates.verify');

Route::middleware(['auth:sanctum', 'role:'.Role::Learner->value])->group(function (): void {
    Route::post('/logout', [AccountController::class, 'logout'])->name('api.logout');
    Route::get('/me', [AccountController::class, 'me'])->name('api.me');
    Route::get('/user', [AccountController::class, 'me'])->name('api.user');
    Route::post('/consent', [AccountController::class, 'consent'])->name('api.consent');
    Route::put('/profile', [AccountController::class, 'updateProfile'])->name('api.profile.update');
    Route::put('/profile/password', [AccountController::class, 'updatePassword'])
        ->name('api.profile.password');
    Route::delete('/account', [AccountController::class, 'deleteAccount'])->name('api.account.destroy');
});

// FR-L08–FR-L14, FR-S03: learner material API is scoped to the token owner and requires consent.
Route::middleware(['auth:sanctum', 'role:'.Role::Learner->value, 'learner.consent'])->group(function (): void {
    Route::get('/modules', [LearnerMaterialController::class, 'index'])->name('api.modules.index');
    Route::get('/modules/trending', [LearnerMaterialController::class, 'trending'])
        ->name('api.modules.trending');
    Route::get('/modules/{module}', [LearnerMaterialController::class, 'showModule'])->name('api.modules.show');
    Route::get('/units/{unit}', [LearnerMaterialController::class, 'showUnit'])
        ->middleware('learner.module.access')
        ->name('api.units.show');
    // FR-L39, AC-68, AC-69: both downloads use learner consent and module-access middleware.
    Route::get('/units/{unit}/reading.pdf', [LearnerReadingDownloadController::class, 'unit'])
        ->middleware(['learner.module.access', 'throttle:api-unit-reading-download'])
        ->whereNumber('unit')
        ->name('api.units.reading.download');
    Route::get('/modules/{module}/reading.pdf', [LearnerReadingDownloadController::class, 'module'])
        ->middleware(['learner.module.access', 'throttle:api-module-reading-download'])
        ->whereNumber('module')
        ->name('api.modules.reading.download');
    Route::put('/units/{unit}/progress', [LearnerMaterialController::class, 'updateProgress'])
        ->middleware('learner.module.access')
        ->name('api.units.progress.update');
    Route::post('/units/{unit}/complete', [LearnerMaterialController::class, 'complete'])
        ->middleware('learner.module.access')
        ->name('api.units.complete');
    Route::get('/home', [LearnerMaterialController::class, 'home'])->name('api.home');

    // FR-L24–FR-L27: private history, progress, and badge data for the token owner.
    Route::get('/progress', [LearnerHistoryController::class, 'progress'])->name('api.progress');
    Route::get('/history/modules/{module}', [LearnerHistoryController::class, 'moduleHistory'])
        ->name('api.history.modules.show');
    Route::get('/badges', [LearnerHistoryController::class, 'badges'])->name('api.badges');
    Route::get('/certificates', [CertificateController::class, 'index'])
        ->name('api.certificates.index');
    Route::get('/certificates/{certificate}', [CertificateController::class, 'show'])
        ->whereNumber('certificate')
        ->name('api.certificates.show');
    Route::get('/certificates/{certificate}/pdf', [CertificateController::class, 'download'])
        ->whereNumber('certificate')
        ->name('api.certificates.download');

    // FR-L17–FR-L23, FR-L28–FR-L30: learner evaluation API.
    Route::get('/modules/{module}/tests/{type}', [LearnerEvaluationController::class, 'testInfo'])
        ->name('api.tests.info');
    Route::post('/modules/{module}/tests/{type}/start', [LearnerEvaluationController::class, 'startTest'])
        ->middleware('learner.module.access')
        ->name('api.tests.start');
    Route::get('/modules/{module}/pre-test', [LearnerEvaluationController::class, 'testInfo'])
        ->defaults('type', 'pre')
        ->name('api.pre-test.info');
    Route::post('/modules/{module}/pre-test/attempts', [LearnerEvaluationController::class, 'startTest'])
        ->defaults('type', 'pre')
        ->middleware('learner.module.access')
        ->name('api.pre-test.attempts.store');
    Route::put('/test-attempts/{attempt}/answers', [LearnerEvaluationController::class, 'saveAnswers'])
        ->middleware('learner.module.access')
        ->name('api.test-attempts.answers');
    Route::post('/test-attempts/{attempt}/finish', [LearnerEvaluationController::class, 'finishTest'])
        ->middleware('learner.module.access')
        ->name('api.test-attempts.finish');
    Route::get('/test-attempts/{attempt}/result', [LearnerEvaluationController::class, 'testResult'])
        ->name('api.test-attempts.result');
    Route::get('/units/{unit}/quiz', [LearnerEvaluationController::class, 'unitQuiz'])
        ->middleware('learner.module.access')
        ->name('api.units.quiz');
    Route::post('/units/{unit}/quiz/submit', [LearnerEvaluationController::class, 'submitUnitQuiz'])
        ->middleware('learner.module.access')
        ->name('api.units.quiz.submit');

    // FR-L31–FR-L35: forum routes require consent and a completed module pre-test.
    Route::middleware(['learner.module.access', 'learner.forum.open'])->group(function (): void {
        Route::get('/modules/{module}/forum', [LearnerForumController::class, 'index'])
            ->name('api.forum.topics.index');
        Route::post('/modules/{module}/forum/topics', [LearnerForumController::class, 'storeTopic'])
            ->middleware('throttle:api-forum-topics')
            ->name('api.forum.topics.store');
        Route::get('/forum/posts/{post}', [LearnerForumController::class, 'show'])
            ->name('api.forum.posts.show');
        Route::post('/forum/posts/{post}/replies', [LearnerForumController::class, 'reply'])
            ->middleware('throttle:api-forum-replies')
            ->name('api.forum.posts.replies.store');
        Route::post('/forum/posts/{post}/report', [LearnerForumController::class, 'report'])
            ->middleware('throttle:api-forum-reports')
            ->name('api.forum.posts.report');
    });
});

Route::get('/units/{unit}/material/images/{image}', [UnitMaterialImageController::class, 'showForLearner'])
    ->middleware(['auth:sanctum', 'role:learner', 'learner.consent', 'learner.module.access'])
    ->where('image', '[A-Za-z0-9.-]+')
    ->name('api.units.material-images.show');
