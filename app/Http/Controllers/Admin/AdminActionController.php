<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminAudit;
use App\Models\Article\Article;
use App\Models\Article\ArticleCategory;
use App\Models\Competition\Competition;
use App\Models\Organizer\Organizer;
use App\Models\Player\Player;
use App\Models\User;
use App\Models\Venue\Venue;
use App\Services\Notifications\DatabaseNotificationService;
use App\Support\AdminNavigation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class AdminActionController extends Controller
{
    public function __construct(private readonly DatabaseNotificationService $notifications) {}

    public function verifyPlayer(Request $request, Player $player)
    {
        $before = ['verified_at' => $player->verified_at?->toISOString(), 'verified_by' => $player->verified_by];
        $updated = app(\App\Services\Player\PlayerVerificationService::class)->verify($player->id, $request->user());
        $this->audit($request, 'player.verified', $updated, $before, ['verified_at' => $updated->verified_at?->toISOString(), 'verified_by' => $updated->verified_by]);
        return back()->with('success', 'Player verified.');
    }

    public function unverifyPlayer(Request $request, Player $player)
    {
        $before = ['verified_at' => $player->verified_at?->toISOString(), 'verified_by' => $player->verified_by];
        $updated = app(\App\Services\Player\PlayerVerificationService::class)->unverify($player->id, $request->user());
        $this->audit($request, 'player.unverified', $updated, $before, ['verified_at' => $updated->verified_at?->toISOString(), 'verified_by' => $updated->verified_by, 'unverified_at' => $updated->unverified_at?->toISOString(), 'unverified_by' => $updated->unverified_by]);
        return back()->with('success', 'Player verification removed.');
    }

    public function playerBlock(Request $request, Player $player)
    {
        abort_if($player->is_placeholder || $player->user?->is_placeholder, 404);
        $before = ['admin_blocked' => $player->admin_blocked];
        $player->forceFill(['admin_blocked' => true])->save();
        if (! $before['admin_blocked']) {
            $this->notifyAccessChanged($player->user, 'player.access.changed', 'Player Access Blocked', 'Your Player profile access has been blocked.', 'تم حظر الوصول إلى ملف اللاعب', 'تم حظر الوصول إلى ملف اللاعب الخاص بك.', 'player', $player->getKey(), 'player:'.$player->getKey().':access:blocked:'.$player->getRawOriginal('updated_at'));
        }
        $this->audit($request, 'player.blocked', $player, $before, ['admin_blocked' => true]);
        return back()->with('success', 'Player access blocked.');
    }

    public function playerUnblock(Request $request, Player $player)
    {
        abort_if($player->is_placeholder || $player->user?->is_placeholder, 404);
        $before = ['admin_blocked' => $player->admin_blocked];
        $player->forceFill(['admin_blocked' => false])->save();
        if ($before['admin_blocked']) {
            $this->notifyAccessChanged($player->user, 'player.access.changed', 'Player Access Restored', 'Your Player profile access has been restored.', 'تمت استعادة الوصول إلى ملف اللاعب', 'تمت استعادة الوصول إلى ملف اللاعب الخاص بك.', 'player', $player->getKey(), 'player:'.$player->getKey().':access:restored:'.$player->getRawOriginal('updated_at'));
        }
        $this->audit($request, 'player.unblocked', $player, $before, ['admin_blocked' => false]);
        return back()->with('success', 'Player access restored.');
    }

    public function organizerBlock(Request $request, Organizer $organizer)
    {
        if ($organizer->user_id === $request->user()->id) {
            return back()->with('error', 'You cannot block your own active account.');
        }
        $before = ['admin_blocked' => $organizer->admin_blocked];
        $organizer->forceFill(['admin_blocked' => true])->save();
        if (! $before['admin_blocked']) {
            $this->notifyAccessChanged($organizer->user, 'organizer.access.changed', 'Organizer Access Blocked', 'Access to your Organizer workspace has been blocked.', 'تم حظر الوصول إلى مساحة المنظّم', 'تم حظر الوصول إلى مساحة المنظّم الخاصة بك.', 'organizer', $organizer->getKey(), 'organizer:'.$organizer->getKey().':access:blocked:'.$organizer->getRawOriginal('updated_at'));
        }
        $this->audit($request, 'organizer.blocked', $organizer, $before, ['admin_blocked' => true]);
        return back()->with('success', 'Organizer management access blocked.');
    }

    public function organizerUnblock(Request $request, Organizer $organizer)
    {
        $before = ['admin_blocked' => $organizer->admin_blocked];
        $organizer->forceFill(['admin_blocked' => false])->save();
        if ($before['admin_blocked']) {
            $this->notifyAccessChanged($organizer->user, 'organizer.access.changed', 'Organizer Access Restored', 'Access to your Organizer workspace has been restored.', 'تمت استعادة الوصول إلى مساحة المنظّم', 'تمت استعادة الوصول إلى مساحة المنظّم الخاصة بك.', 'organizer', $organizer->getKey(), 'organizer:'.$organizer->getKey().':access:restored:'.$organizer->getRawOriginal('updated_at'));
        }
        $this->audit($request, 'organizer.unblocked', $organizer, $before, ['admin_blocked' => false]);
        return back()->with('success', 'Organizer management access restored.');
    }

    public function userBlock(Request $request, User $user)
    {
        if ($error = $this->adminTargetError($request, $user)) return back()->with('error', $error);
        $before = ['status' => $user->status];
        $user->forceFill(['status' => 'BLOCKED'])->save();
        $user->tokens()->delete();
        if ($before['status'] !== 'BLOCKED') {
            $this->notifyAccessChanged($user, 'account.access.changed', 'Account Access Blocked', 'Your account access has been blocked.', 'تم حظر الوصول إلى الحساب', 'تم حظر الوصول إلى حسابك.', 'account', $user->getKey(), 'user:'.$user->getKey().':access:blocked:'.$user->getRawOriginal('updated_at'));
        }
        $this->audit($request, 'user.blocked', $user, $before, ['status' => $user->status]);
        return back()->with('success', 'Account blocked and existing API tokens revoked.');
    }

    public function userUnblock(Request $request, User $user)
    {
        if (in_array($user->type, ['admin', 'management'], true)) return back()->with('error', 'Administrative accounts cannot be changed here.');
        $before = ['status' => $user->status];
        if ($user->status !== 'ACTIVE') $user->forceFill(['status' => 'ACTIVE'])->save();
        if ($before['status'] !== 'ACTIVE') {
            $this->notifyAccessChanged($user, 'account.access.changed', 'Account Access Restored', 'Your account access has been restored.', 'تمت استعادة الوصول إلى الحساب', 'تمت استعادة الوصول إلى حسابك.', 'account', $user->getKey(), 'user:'.$user->getKey().':access:restored:'.$user->getRawOriginal('updated_at'));
        }
        $this->audit($request, 'user.unblocked', $user, $before, ['status' => $user->status]);
        return back()->with('success', 'Account restored.');
    }

    public function deleteUser(Request $request, User $user)
    {
        $returnTo = AdminNavigation::safeReturnTo($request, $request->input('return_to'), 'admin.users.destroy') ?? route('admin.users.index');
        if ($error = $this->adminTargetError($request, $user)) {
            return redirect()->to($returnTo)->with('error', $error);
        }
        $before = ['status' => $user->status, 'deleted_at' => $user->deleted_at];
        DB::transaction(function () use ($user, $request, $before) {
            $user->forceFill(['status' => 'BLOCKED'])->save();
            $user->tokens()->delete();
            \App\Models\ForgetPassword::where('email', $user->email)->delete();
            $user->delete();
            $this->audit($request, 'user.deleted', $user, $before, ['status' => 'BLOCKED', 'deleted_at' => now()->toISOString()]);
        });
        return redirect()->to($returnTo)->with('success', 'User account deleted. Historical records were preserved.');
    }

    public function deletePlayer(Request $request, Player $player)
    {
        $returnTo = AdminNavigation::safeReturnTo($request, $request->input('return_to'), 'admin.players.destroy') ?? route('admin.players.index');
        $before = ['deleted_at' => $player->deleted_at];
        $player->delete();
        $this->audit($request, 'player.deleted', $player, $before, ['deleted_at' => $player->deleted_at?->toISOString()]);
        return redirect()->to($returnTo)->with('success', 'Player profile removed from active listings; match history was preserved.');
    }

    public function deleteOrganizer(Request $request, Organizer $organizer)
    {
        $returnTo = AdminNavigation::safeReturnTo($request, $request->input('return_to'), 'admin.organizers.destroy') ?? route('admin.organizers.index');
        if ($organizer->user_id === $request->user()->id) {
            return redirect()->to($returnTo)->with('error', 'You cannot delete your own active account.');
        }
        $before = ['deleted_at' => $organizer->deleted_at];
        $organizer->delete();
        $this->audit($request, 'organizer.deleted', $organizer, $before, ['deleted_at' => $organizer->deleted_at?->toISOString()]);
        return redirect()->to($returnTo)->with('success', 'Organizer profile archived. Competitions and historical records were preserved.');
    }

    public function deleteCompetition(Request $request, Competition $competition)
    {
        $returnTo = AdminNavigation::safeReturnTo($request, $request->input('return_to'), 'admin.competitions.destroy') ?? route('admin.competitions.index');
        if ($competition->matches()->exists() || $competition->registrations()->exists()) {
            return redirect()->to($returnTo)
                ->with('error', 'This Competition has match or registration history and cannot be deleted.');
        }

        $documentPaths = $competition->documents()->pluck('stored_path')->all();
        $coverPath = $competition->getRawOriginal('cover');
        $before = ['type' => $competition->type, 'name' => $competition->name, 'status' => $competition->status];
        DB::transaction(fn () => $competition->delete());
        Storage::disk('uploads')->delete(array_filter([...$documentPaths, $coverPath]));
        $this->audit($request, 'competition.deleted', $competition, $before, null);
        return redirect()->to($returnTo)->with('success', 'Competition deleted.');
    }

    public function deleteArticle(Request $request, Article $article)
    {
        $returnTo = AdminNavigation::safeReturnTo($request, $request->input('return_to'), 'admin.content.articles.destroy') ?? route('admin.content.index');
        $before = ['title' => $article->title, 'status' => $article->status];
        $article->delete();
        $this->audit($request, 'article.deleted', $article, $before, ['deleted_at' => $article->deleted_at?->toISOString()]);
        return redirect()->to($returnTo)->with('success', 'Article removed from public and Admin listings.');
    }

    public function deleteCategory(Request $request, ArticleCategory $category)
    {
        if ($category->articles()->exists()) {
            return back()->with('error', 'This category is in use. Deactivate it instead of deleting it.');
        }
        $before = ['name' => $category->name, 'slug' => $category->slug];
        $category->delete();
        $this->audit($request, 'article_category.deleted', $category, $before, null);
        return back()->with('success', 'Category deleted.');
    }

    public function deleteVenue(Request $request, Venue $venue)
    {
        if ($venue->matches()->exists() || $venue->competitions()->exists()) {
            return back()->with('error', 'This venue is linked to a match or Competition and cannot be deleted.');
        }
        $before = ['name' => $venue->name];
        $venue->delete();
        $this->audit($request, 'venue.deleted', $venue, $before, ['deleted_at' => $venue->deleted_at?->toISOString()]);
        return back()->with('success', 'Venue archived.');
    }

    private function adminTargetError(Request $request, User $user): ?string
    {
        if ($user->is_placeholder) return 'Placeholder player accounts are not available for account management.';
        if ($user->id === $request->user()->id) return 'You cannot block or delete your own active account.';
        if (in_array($user->type, ['admin', 'management'], true)) return 'Administrative accounts are protected from general account management actions.';

        return null;
    }

    private function notifyAccessChanged(
        ?User $recipient,
        string $event,
        string $titleEn,
        string $bodyEn,
        string $titleAr,
        string $bodyAr,
        string $actionType,
        int|string $actionId,
        string $transitionKey,
    ): void {
        if (! $recipient) {
            return;
        }

        $this->notifications->dispatchSimple(
            [$recipient],
            $event,
            $titleEn,
            $bodyEn,
            $titleAr,
            $bodyAr,
            $actionType,
            $actionId,
            $transitionKey,
            auth()->id() === null ? null : (int) auth()->id(),
        );
    }

    private function audit(Request $request, string $action, $target, ?array $before = null, ?array $after = null): void
    {
        AdminAudit::create([
            'actor_user_id' => $request->user()->id,
            'action' => $action,
            'target_type' => $target::class,
            'target_id' => $target->getKey(),
            'before_state' => $before,
            'after_state' => $after,
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 2000),
        ]);
    }
}
