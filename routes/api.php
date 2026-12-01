<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\Subscription\PackageRequestController;
use App\Http\Controllers\Api\HomeController;
use App\Http\Controllers\Api\OrganizerPackageController;
use App\Http\Controllers\Api\CountryController;
use App\Http\Controllers\Api\DisciplineController;
use App\Http\Controllers\Api\Admin\PlayerVerificationController;
use App\Http\Controllers\Api\Organizer\OrganizerController;
use App\Http\Controllers\Api\Organizer\OrganizerDashboardController;
use App\Http\Controllers\Api\Organizer\CompetitionMatchGenerationController;
use App\Http\Controllers\Api\Organizer\OrganizerCompetitionMatchesController;
use App\Http\Controllers\Api\Organizer\MatchScoringController;
use App\Http\Controllers\Api\Organizer\MatchScoringAccessController;
use App\Http\Controllers\Api\Organizer\CompetitionMatchWinnerController;
use App\Http\Controllers\Api\Organizer\CompetitionMatchScheduleController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\Player\PlayerController;
use App\Http\Controllers\Api\Player\PlayerCompetitionHistoryController;
use App\Http\Controllers\Api\Venue\VenueController;
use App\Http\Controllers\Api\Competition\CompetitionController;
use App\Http\Controllers\Api\Competition\LeagueCompetitionReadController;
use App\Http\Controllers\Api\Competition\CompetitionDocumentController;
use App\Http\Controllers\Api\CompetitionRegistrationController;
use App\Http\Controllers\Api\OrganizerCompetitionRegistrationController;
use App\Http\Controllers\Api\Organizer\CompetitionInvitationController;
use App\Http\Controllers\Api\Player\PlayerCompetitionInvitationController;
use App\Http\Controllers\Api\Article\ArticleCategoryController;
use App\Http\Controllers\Api\Article\ArticleController;
use App\Http\Controllers\Api\Article\OrganizerArticleController;
use App\Http\Controllers\Api\Article\AdminArticleController;
use App\Http\Controllers\Api\Live\LiveController;
use App\Http\Controllers\Api\Notification\NotificationController;
use App\Http\Controllers\Api\Matches\PublicMatchDetailsController;
use App\Http\Controllers\Api\Matches\SharedMatchScoringController;
use App\Http\Controllers\Api\ChallengeController;
use App\Http\Controllers\Api\ChallengeScoringAccessController;
use App\Http\Controllers\Api\Challenges\SharedChallengeScoringController;
use App\Http\Middleware\AuthenticateMatchScoringAccess;
use App\Http\Middleware\AuthenticateChallengeScoringAccess;
use App\Http\Middleware\ScoringResponseSecurityHeaders;
use App\Http\Controllers\Admin\AdminImpersonationController;
use Illuminate\Support\Facades\Route;
/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| All routes here are prefixed with /api automatically.
| Protected routes require a valid Sanctum token via auth:sanctum middleware.
|
*/

Route::prefix('auth')->group(function () {
    Route::middleware('throttle:auth')->group(function () {
        Route::post('facebook/exchange', [\App\Http\Controllers\Auth\FacebookAuthController::class, 'exchange']);
        Route::post('facebook/complete', [\App\Http\Controllers\Auth\FacebookAuthController::class, 'complete']);
        Route::post('facebook/verify', [\App\Http\Controllers\Auth\FacebookAuthController::class, 'verify']);
        Route::post('google/exchange', [\App\Http\Controllers\Auth\GoogleAuthController::class, 'exchange']);
        Route::post('login', [AuthController::class, 'login']);
        Route::post('forget-password', [AuthController::class, 'forgetPassword']);
        Route::post('verify-forget-password', [AuthController::class, 'verifyForgetPassword']);
        Route::post('register', [AuthController::class, 'register']);
        Route::post('verify', [AuthController::class, 'verify']);
    });

    Route::post('logout', [AuthController::class, 'logout'])
        ->middleware(['auth:sanctum', 'active.account']);
    Route::post('facebook/link', [\App\Http\Controllers\Auth\FacebookAuthController::class, 'link'])
        ->middleware(['auth:sanctum', 'active.account', 'throttle:auth']);
});

Route::get('profile', [ProfileController::class, 'show'])
    ->middleware(['auth:sanctum', 'active.account']);

Route::put('profile', [ProfileController::class, 'update'])
    ->middleware(['auth:sanctum', 'active.account']);

Route::put('profile/email', [ProfileController::class, 'requestEmailChange'])
    ->middleware(['auth:sanctum', 'active.account', 'throttle:auth']);

Route::post('profile/email/verify', [ProfileController::class, 'verifyEmailChange'])
    ->middleware(['auth:sanctum', 'active.account', 'throttle:auth']);

Route::put('profile/password', [ProfileController::class, 'changePassword'])
    ->middleware(['auth:sanctum', 'active.account']);

Route::get('countries', [CountryController::class, 'index']);
Route::get('home', [HomeController::class, 'index']);
Route::get('organizer-packages', [OrganizerPackageController::class, 'index']);
Route::post('admin/impersonation/exit', [AdminImpersonationController::class, 'exit'])
    ->middleware(['auth:sanctum', 'active.account']);

Route::get('players', [PlayerController::class, 'index']);
Route::get('disciplines', [DisciplineController::class, 'index']);
Route::get('players/{player}/competitions', [PlayerCompetitionHistoryController::class, 'publicCompetitions'])->whereNumber('player');
Route::get('players/{player}/matches', [PlayerCompetitionHistoryController::class, 'publicMatches'])->whereNumber('player');
Route::get('players/{player}/competition-summary', [PlayerCompetitionHistoryController::class, 'publicSummary'])->whereNumber('player');
Route::get('players/{player}', [PlayerController::class, 'show'])->whereNumber('player');

Route::get('live-tournaments', [LiveController::class, 'tournaments']);
Route::get('live-tournaments/{competition}/matches', [LiveController::class, 'tournamentMatches'])->whereNumber('competition');
Route::get('live-matches/{match}', [LiveController::class, 'show'])->whereNumber('match');
Route::get('live-matches/{match}/game-log', [LiveController::class, 'gameLog'])->whereNumber('match');
Route::get('live-matches/{match}/head-to-head', [LiveController::class, 'headToHead'])->whereNumber('match');
Route::get('matches/{match}/details', [PublicMatchDetailsController::class, 'show'])->whereNumber('match');
Route::get('matches/{match}/game-log', [PublicMatchDetailsController::class, 'gameLog'])->whereNumber('match');
Route::get('challenges', [ChallengeController::class, 'index']);
Route::get('challenges/{challenge}', [ChallengeController::class, 'show'])->whereNumber('challenge');
Route::get('challenges/{challenge}/score', [ChallengeController::class, 'score'])->whereNumber('challenge');
Route::get('challenges/{challenge}/units', [ChallengeController::class, 'units'])->whereNumber('challenge');

Route::get('shared-scoring', [SharedMatchScoringController::class, 'show'])
    ->middleware(['throttle:shared-scoring-read', AuthenticateMatchScoringAccess::class, ScoringResponseSecurityHeaders::class]);
Route::post('shared-scoring/score', [SharedMatchScoringController::class, 'submit'])
    ->middleware(['throttle:shared-scoring-submit', AuthenticateMatchScoringAccess::class, ScoringResponseSecurityHeaders::class]);
Route::post('shared-scoring/complete', [SharedMatchScoringController::class, 'complete'])
    ->middleware(['throttle:shared-scoring-submit', AuthenticateMatchScoringAccess::class, ScoringResponseSecurityHeaders::class]);

Route::get('shared-challenge-scoring/{challenge}', [SharedChallengeScoringController::class, 'show'])
    ->whereNumber('challenge')->middleware(['throttle:shared-scoring-read', AuthenticateChallengeScoringAccess::class, ScoringResponseSecurityHeaders::class]);
Route::post('shared-challenge-scoring/{challenge}/units', [SharedChallengeScoringController::class, 'startUnit'])
    ->whereNumber('challenge')->middleware(['throttle:shared-scoring-submit', AuthenticateChallengeScoringAccess::class, ScoringResponseSecurityHeaders::class]);
Route::patch('shared-challenge-scoring/{challenge}/units/{unit}/score', [SharedChallengeScoringController::class, 'scoreUnit'])
    ->whereNumber('challenge')->whereNumber('unit')->middleware(['throttle:shared-scoring-submit', AuthenticateChallengeScoringAccess::class, ScoringResponseSecurityHeaders::class]);
Route::post('shared-challenge-scoring/{challenge}/units/{unit}/shots', [SharedChallengeScoringController::class, 'shot'])
    ->whereNumber('challenge')->whereNumber('unit')->middleware(['throttle:shared-scoring-submit', AuthenticateChallengeScoringAccess::class, ScoringResponseSecurityHeaders::class]);
Route::post('shared-challenge-scoring/{challenge}/units/{unit}/shots/undo', [SharedChallengeScoringController::class, 'undo'])
    ->whereNumber('challenge')->whereNumber('unit')->middleware(['throttle:shared-scoring-submit', AuthenticateChallengeScoringAccess::class, ScoringResponseSecurityHeaders::class]);
Route::post('shared-challenge-scoring/{challenge}/units/{unit}/complete', [SharedChallengeScoringController::class, 'complete'])
    ->whereNumber('challenge')->whereNumber('unit')->middleware(['throttle:shared-scoring-submit', AuthenticateChallengeScoringAccess::class, ScoringResponseSecurityHeaders::class]);
Route::post('shared-challenge-scoring/{challenge}/score-adjustments', [SharedChallengeScoringController::class, 'adjust'])
    ->whereNumber('challenge')->middleware(['throttle:shared-scoring-submit', AuthenticateChallengeScoringAccess::class, ScoringResponseSecurityHeaders::class]);

Route::get('article-categories', [ArticleCategoryController::class, 'index']);
Route::get('articles', [ArticleController::class, 'index']);
Route::get('articles/{slug}', [ArticleController::class, 'show'])->where('slug', '[a-z0-9-]+');

Route::middleware(['auth:sanctum', 'active.account'])->group(function () {
    Route::get('me/challenges', [ChallengeController::class, 'mine']);
    Route::post('challenges', [ChallengeController::class, 'store']);
    Route::delete('challenges/{challenge}', [ChallengeController::class, 'destroy'])->whereNumber('challenge');
    Route::get('challenges/{challenge}/scoring', [ChallengeController::class, 'scoring'])->whereNumber('challenge');
    Route::get('challenges/{challenge}/scoring-access', [ChallengeScoringAccessController::class, 'show'])->whereNumber('challenge');
    Route::post('challenges/{challenge}/scoring-access', [ChallengeScoringAccessController::class, 'store'])
        ->whereNumber('challenge')->middleware(ScoringResponseSecurityHeaders::class);
    Route::post('challenges/{challenge}/scoring-access/revoke', [ChallengeScoringAccessController::class, 'revoke'])->whereNumber('challenge');
    Route::post('challenges/{challenge}/scoring-access/regenerate', [ChallengeScoringAccessController::class, 'regenerate'])
        ->whereNumber('challenge')->middleware(ScoringResponseSecurityHeaders::class);
    Route::post('challenges/{challenge}/units', [ChallengeController::class, 'startUnit'])->whereNumber('challenge');
    Route::patch('challenges/{challenge}/units/{unit}/score', [ChallengeController::class, 'scoreUnit'])->whereNumber('challenge')->whereNumber('unit');
    Route::post('challenges/{challenge}/units/{unit}/shots', [ChallengeController::class, 'shot'])->whereNumber('challenge')->whereNumber('unit');
    Route::post('challenges/{challenge}/units/{unit}/shots/undo', [ChallengeController::class, 'undo'])->whereNumber('challenge')->whereNumber('unit');
    Route::post('challenges/{challenge}/units/{unit}/complete', [ChallengeController::class, 'complete'])->whereNumber('challenge')->whereNumber('unit');
    Route::post('challenges/{challenge}/score-adjustments', [ChallengeController::class, 'adjust'])->whereNumber('challenge');
    Route::post('challenges/{challenge}/cancel', [ChallengeController::class, 'cancel'])->whereNumber('challenge');
    Route::post('package-requests', [PackageRequestController::class, 'store']);
    Route::get('me/subscriptions', [PackageRequestController::class, 'subscriptions']);
    Route::get('me/package-requests', [PackageRequestController::class, 'mine']);
    Route::get('admin/package-requests', [PackageRequestController::class, 'index'])->middleware('admin.permission:package_requests.view');
    Route::patch('admin/package-requests/{packageRequest}/read', [PackageRequestController::class, 'read'])->middleware('admin.permission:package_requests.update');
    Route::post('admin/package-requests/{packageRequest}/approve', [PackageRequestController::class, 'approve'])->middleware(['admin.permission:package_requests.update', 'admin.permission:subscriptions.assign']);
    Route::post('admin/package-requests/{packageRequest}/reject', [PackageRequestController::class, 'reject'])->middleware('admin.permission:package_requests.update');
    Route::post('admin/users/{user}/assign-package', [PackageRequestController::class, 'assign'])->middleware('admin.permission:subscriptions.assign');

    Route::get('me/notifications', [NotificationController::class, 'index']);
    Route::get('me/notifications/unread-count', [NotificationController::class, 'unreadCount']);
    Route::patch('me/notifications/read-all', [NotificationController::class, 'markAllRead']);
    Route::patch('me/notifications/{id}/read', [NotificationController::class, 'markRead'])->whereUuid('id');

    Route::post('admin/players/{player}/verify', [PlayerVerificationController::class, 'verify'])->whereNumber('player')->middleware('admin.permission:players.verify');
    Route::post('admin/players/{player}/unverify', [PlayerVerificationController::class, 'unverify'])->whereNumber('player')->middleware('admin.permission:players.verify');

    Route::get('organizer/articles', [OrganizerArticleController::class, 'index'])->name('organizer.articles.index');
    Route::post('organizer/articles', [OrganizerArticleController::class, 'store'])->name('organizer.articles.store');
    Route::get('organizer/articles/{article}', [OrganizerArticleController::class, 'show'])->whereNumber('article')->name('organizer.articles.show');
    Route::patch('organizer/articles/{article}', [OrganizerArticleController::class, 'update'])->whereNumber('article')->name('organizer.articles.update');
    Route::post('organizer/articles/{article}/submit', [OrganizerArticleController::class, 'submit'])->whereNumber('article')->name('organizer.articles.submit');
    Route::delete('organizer/articles/{article}', [OrganizerArticleController::class, 'destroy'])->whereNumber('article')->name('organizer.articles.destroy');

    Route::get('admin/article-categories', [ArticleCategoryController::class, 'adminIndex'])->middleware('admin.permission:content.view');
    Route::post('admin/article-categories', [ArticleCategoryController::class, 'store'])->middleware('admin.permission:content.categories.create');
    Route::patch('admin/article-categories/{category}', [ArticleCategoryController::class, 'update'])->whereNumber('category')->middleware('admin.permission:content.categories.update');
    Route::delete('admin/article-categories/{category}', [ArticleCategoryController::class, 'destroy'])->whereNumber('category')->middleware('admin.permission:content.categories.delete');

    Route::get('admin/articles', [AdminArticleController::class, 'index'])->middleware('admin.permission:content.view')->name('admin.articles.index');
    Route::get('admin/articles/{article}', [AdminArticleController::class, 'show'])->whereNumber('article')->middleware('admin.permission:content.view')->name('admin.articles.show');
    Route::post('admin/articles/{article}/approve', [AdminArticleController::class, 'approve'])->whereNumber('article')->middleware('admin.permission:content.articles.moderate')->name('admin.articles.approve');
    Route::post('admin/articles/{article}/reject', [AdminArticleController::class, 'reject'])->whereNumber('article')->middleware('admin.permission:content.articles.moderate')->name('admin.articles.reject');
    Route::patch('admin/articles/{article}/featured', [AdminArticleController::class, 'featured'])->whereNumber('article')->middleware('admin.permission:content.articles.feature')->name('admin.articles.featured');
});

Route::put('player-profile', [PlayerController::class, 'upsertProfile'])
    ->middleware(['auth:sanctum', 'active.account']);

Route::get('organizer-profile', [OrganizerController::class, 'show'])
    ->middleware(['auth:sanctum', 'active.account']);

Route::put('organizer-profile', [OrganizerController::class, 'upsertProfile'])
    ->middleware(['auth:sanctum', 'active.account']);

Route::middleware(['auth:sanctum', 'active.account'])->group(function () {
    Route::get('organizer/dashboard', [OrganizerDashboardController::class, 'show']);
    Route::get('me/competition-invitations', [PlayerCompetitionInvitationController::class, 'index']);
    Route::post('competitions/{competition}/registrations', [CompetitionRegistrationController::class, 'join'])
        ->whereNumber('competition');
    Route::get('me/competition-registrations', [CompetitionRegistrationController::class, 'indexMine']);
    Route::get('me/competitions', [PlayerCompetitionHistoryController::class, 'myCompetitions']);
    Route::get('me/matches', [PlayerCompetitionHistoryController::class, 'myMatches']);
    Route::get('me/competition-summary', [PlayerCompetitionHistoryController::class, 'mySummary']);
    Route::get('registrations/{registration}', [CompetitionRegistrationController::class, 'showMine'])
        ->whereNumber('registration');
    Route::patch('registrations/{registration}/payment-method', [CompetitionRegistrationController::class, 'changePaymentMethod'])
        ->whereNumber('registration');
    Route::post('registrations/{registration}/payment-proof', [CompetitionRegistrationController::class, 'uploadPaymentProof'])
        ->whereNumber('registration');
    Route::get('registrations/{registration}/payment-proof', [CompetitionRegistrationController::class, 'showPaymentProof'])
        ->whereNumber('registration')
        ->name('registrations.payment-proof.show');
    Route::get('registrations/{registration}/payment-proof-attempts/{attempt}', [CompetitionRegistrationController::class, 'showPaymentProofAttempt'])
        ->whereNumber('registration')->whereNumber('attempt')->name('registrations.payment-proof-attempt.show');

    Route::get('organizer/registrations', [OrganizerCompetitionRegistrationController::class, 'indexAll']);
    Route::get('organizer/competitions/{competition}/registrations', [OrganizerCompetitionRegistrationController::class, 'index'])
        ->whereNumber('competition');
    Route::get('organizer/registrations/{registration}', [OrganizerCompetitionRegistrationController::class, 'show'])
        ->whereNumber('registration');
    Route::put('organizer/registrations/{registration}/payment-link', [OrganizerCompetitionRegistrationController::class, 'preparePaymentLink'])
        ->whereNumber('registration');
    Route::put('organizer/registrations/{registration}/payment-instructions', [OrganizerCompetitionRegistrationController::class, 'preparePaymentInstructions'])
        ->whereNumber('registration');
    Route::post('organizer/registrations/{registration}/cash-receipt', [OrganizerCompetitionRegistrationController::class, 'confirmCashReceipt'])
        ->whereNumber('registration');
    Route::post('organizer/registrations/{registration}/approve', [OrganizerCompetitionRegistrationController::class, 'approve'])
        ->whereNumber('registration');
    Route::post('organizer/registrations/{registration}/reject', [OrganizerCompetitionRegistrationController::class, 'reject'])
        ->whereNumber('registration');
    Route::post('organizer/registrations/{registration}/reject-payment', [OrganizerCompetitionRegistrationController::class, 'rejectPayment'])
        ->whereNumber('registration');

    Route::get('organizer/competitions', [CompetitionController::class, 'organizerIndex']);
    Route::get('organizer/competitions/{competition}/invitable-players', [CompetitionInvitationController::class, 'invitablePlayers'])
        ->whereNumber('competition');
    Route::post('organizer/competitions/{competition}/invitations', [CompetitionInvitationController::class, 'store'])
        ->whereNumber('competition');
    Route::get('organizer/competitions/{competition}/invitations', [CompetitionInvitationController::class, 'index'])
        ->whereNumber('competition');
    Route::delete('organizer/competitions/{competition}/invitations/{invitation}', [CompetitionInvitationController::class, 'destroy'])
        ->whereNumber('competition')->whereNumber('invitation');
    Route::post('organizer/matches/generate', [CompetitionMatchGenerationController::class, 'store']);
    Route::get('organizer/matches/upcoming', [OrganizerCompetitionMatchesController::class, 'upcoming'])
        ->name('organizer.matches.upcoming');
    Route::get('organizer/matches', [OrganizerCompetitionMatchesController::class, 'all'])
        ->name('organizer.matches.index');
    Route::get('organizer/matches/in-progress-or-unscheduled', [OrganizerCompetitionMatchesController::class, 'inProgressOrUnscheduled'])
        ->name('organizer.matches.in-progress-or-unscheduled');
    Route::put('organizer/matches/{match}/schedule', [CompetitionMatchScheduleController::class, 'update'])
        ->whereNumber('match');
    Route::put('organizer/matches/{match}/winner', [CompetitionMatchWinnerController::class, 'update'])
        ->whereNumber('match');
    Route::get('organizer/matches/{match}/scoring', [MatchScoringController::class, 'show'])->whereNumber('match');
    Route::patch('organizer/matches/{match}/score', [MatchScoringController::class, 'updateMatchScore'])
        ->whereNumber('match');
    Route::post('organizer/matches/{match}/score-draft', [MatchScoringController::class, 'submitDraft'])->whereNumber('match');
    Route::get('organizer/matches/{match}/scoring-access', [MatchScoringAccessController::class, 'show'])->whereNumber('match');
    Route::post('organizer/matches/{match}/scoring-access', [MatchScoringAccessController::class, 'store'])
        ->whereNumber('match')->middleware(ScoringResponseSecurityHeaders::class);
    Route::post('organizer/matches/{match}/scoring-access/revoke', [MatchScoringAccessController::class, 'revoke'])->whereNumber('match');
    Route::post('organizer/matches/{match}/scoring-access/regenerate', [MatchScoringAccessController::class, 'regenerate'])
        ->whereNumber('match')->middleware(ScoringResponseSecurityHeaders::class);
    Route::post('organizer/matches/{match}/start', [MatchScoringController::class, 'start'])->whereNumber('match');
    Route::post('organizer/matches/{match}/units', [MatchScoringController::class, 'startNext'])->whereNumber('match');
    Route::patch('organizer/matches/{match}/units/{unit}/score', [MatchScoringController::class, 'score'])->whereNumber('match')->whereNumber('unit');
    Route::post('organizer/matches/{match}/units/{unit}/shots', [MatchScoringController::class, 'shot'])->whereNumber('match')->whereNumber('unit');
    Route::post('organizer/matches/{match}/units/{unit}/shots/undo', [MatchScoringController::class, 'undo'])->whereNumber('match')->whereNumber('unit');
    Route::post('organizer/matches/{match}/units/{unit}/complete', [MatchScoringController::class, 'complete'])->whereNumber('match')->whereNumber('unit');
    Route::get('organizer/competitions/{competition}/matches', [OrganizerCompetitionMatchesController::class, 'index'])
        ->whereNumber('competition');
    Route::get('organizer/competitions/{competition}/standings', [LeagueCompetitionReadController::class, 'standings'])
        ->whereNumber('competition');
    Route::get('organizer/competitions/{competition}', [CompetitionController::class, 'showForOrganizer'])
        ->whereNumber('competition');
    Route::post('competitions', [CompetitionController::class, 'store']);
    Route::patch('competitions/{competition}', [CompetitionController::class, 'update']);
    Route::delete('competitions/{competition}', [CompetitionController::class, 'destroy']);
    Route::post('competitions/{competition}/documents', [CompetitionDocumentController::class, 'store']);
    Route::get('competitions/{competition}/documents', [CompetitionDocumentController::class, 'index']);
    Route::delete('competitions/{competition}/documents/{document}', [CompetitionDocumentController::class, 'destroy']);
    Route::get('venues', [VenueController::class, 'index']);
    Route::post('venues', [VenueController::class, 'store']);
    Route::get('venues/{venue}', [VenueController::class, 'show']);
    Route::put('venues/{venue}', [VenueController::class, 'update']);
    Route::patch('venues/{venue}', [VenueController::class, 'update']);
    Route::delete('venues/{venue}', [VenueController::class, 'destroy']);
});

Route::get('competitions', [CompetitionController::class, 'index']);
Route::get('competitions/{competition}/standings', [LeagueCompetitionReadController::class, 'standings'])
    ->whereNumber('competition')->middleware('optional.impersonation.active');
Route::get('competitions/{competition}/matches', [LeagueCompetitionReadController::class, 'matches'])
    ->whereNumber('competition')->middleware('optional.impersonation.active');
Route::get('competitions/{competition}/players', [LeagueCompetitionReadController::class, 'players'])
    ->whereNumber('competition')->middleware('optional.impersonation.active');
Route::get('competitions/{competition}', [CompetitionController::class, 'show'])
    ->middleware('optional.impersonation.active');
