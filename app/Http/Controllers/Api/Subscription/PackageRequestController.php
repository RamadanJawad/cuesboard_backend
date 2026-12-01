<?php
namespace App\Http\Controllers\Api\Subscription;

use App\Http\Controllers\Controller;
use App\Http\Resources\PackageRequestResource;
use App\Http\Resources\SubscriptionResource;
use App\Models\PackageRequest;
use App\Jobs\SendPackageRequestEmailJob;
use App\Models\SubscriptionPackage;
use App\Models\User;
use App\Services\Subscription\SubscriptionAssignmentService;
use App\Services\Subscription\PackageRequestReviewService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Response;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PackageRequestController extends Controller
{
    public function store(Request $request)
    {
        $data = $request->validate(['requested_package_id' => ['required', 'integer', Rule::exists('subscription_packages', 'id')->where('is_active', true)]]);
        $record = DB::transaction(function () use ($request, $data) {
            $user = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            if (PackageRequest::query()->where('user_id', $user->id)->where('status', 'pending')->exists()) {
                throw ValidationException::withMessages(['requested_package_id' => 'You already have a pending package request.']);
            }
            $package = SubscriptionPackage::query()->findOrFail($data['requested_package_id']);
            $record = PackageRequest::query()->create(['user_id' => $user->id, 'requested_package_id' => $package->id, 'package_snapshot' => $package->only(['name', 'price', 'duration_unit', 'duration_value', 'number_of_competitions', 'max_players_per_competition', 'allow_multiple_scoreboard_devices', 'is_set_score_after_match_completed', 'allow_use_customize_bracket_seed'])]);
            SendPackageRequestEmailJob::dispatch($record->id)->afterCommit();
            return $record;
        });
        return Response::successResponse((new PackageRequestResource($record))->resolve($request), 'Package requested successfully', 201);
    }
    public function mine(Request $request)
    {
        $records = PackageRequest::query()->where('user_id', $request->user()->id)->with('subscription')->latest('id')->get();
        return Response::successResponse(PackageRequestResource::collection($records)->resolve($request), 'Package requests retrieved successfully');
    }
    public function subscriptions(Request $request)
    {
        return Response::successResponse(SubscriptionResource::collection($request->user()->subscriptions()->latest('id')->get())->resolve($request), 'Subscriptions retrieved successfully');
    }
    public function index(Request $request)
    {
        $data = $request->validate(['status' => ['sometimes', Rule::in(['pending', 'approved', 'rejected'])], 'read' => ['sometimes', 'boolean']]);
        $query = PackageRequest::query()->with('subscription')->latest('id');
        if (isset($data['status'])) $query->where('status', $data['status']);
        if (isset($data['read'])) $data['read'] ? $query->whereNotNull('read_at') : $query->whereNull('read_at');
        return Response::successResponse(PackageRequestResource::collection($query->get())->resolve($request), 'Package requests retrieved successfully');
    }
    public function read(Request $request, PackageRequest $packageRequest)
    {
        $data = $request->validate(['read' => ['required', 'boolean']]);
        $packageRequest->forceFill(['read_at' => $data['read'] ? now() : null])->save();
        return Response::successResponse((new PackageRequestResource($packageRequest->load('subscription')))->resolve($request), 'Read state updated');
    }
    public function approve(Request $request, PackageRequest $packageRequest, SubscriptionAssignmentService $service)
    {
        $data = $request->validate(['subscription_package_id' => ['required', 'integer', Rule::exists('subscription_packages', 'id')], 'replace_existing' => ['sometimes', 'boolean']]);
        $target = $packageRequest->user;
        if (!$target) {
            throw ValidationException::withMessages(['user' => 'The requested account is unavailable.']);
        }
        $service->assign($target, $data['subscription_package_id'], $request->user(), $data['replace_existing'] ?? false, $packageRequest->id);
        return Response::successResponse((new PackageRequestResource($packageRequest->refresh()->load('subscription')))->resolve($request), 'Package request approved');
    }
    public function reject(Request $request, PackageRequest $packageRequest, PackageRequestReviewService $service)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:2000']]);
        $record = $service->reject($packageRequest, $request->user(), $data['reason']);
        return Response::successResponse((new PackageRequestResource($record))->resolve($request), 'Package request rejected');
    }
    public function assign(Request $request, User $user, SubscriptionAssignmentService $service)
    {
        $data = $request->validate(['subscription_package_id' => ['required', 'integer', Rule::exists('subscription_packages', 'id')], 'replace_existing' => ['sometimes', 'boolean']]);
        $subscription = $service->assign($user, $data['subscription_package_id'], $request->user(), $data['replace_existing'] ?? false);
        return Response::successResponse((new SubscriptionResource($subscription))->resolve($request), 'Package assigned successfully', 201);
    }
}
