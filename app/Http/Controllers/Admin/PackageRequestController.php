<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PackageRequest;
use App\Models\SubscriptionPackage;
use App\Services\Subscription\PackageRequestReviewService;
use App\Services\Subscription\SubscriptionAssignmentService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PackageRequestController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate(['q' => ['nullable', 'string', 'max:255'], 'status' => ['nullable', Rule::in(['pending', 'approved', 'rejected'])], 'read' => ['nullable', Rule::in(['read', 'unread'])], 'package' => ['nullable', 'integer']]);
        $query = PackageRequest::query()->with(['user', 'requestedPackage', 'subscription.package'])->latest('id');
        if ($search = trim($filters['q'] ?? '')) {
            $query->whereHas('user', fn ($q) => $q->where(fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%")));
        }
        if (! empty($filters['status'])) $query->where('status', $filters['status']);
        if (! empty($filters['package'])) $query->where('requested_package_id', $filters['package']);
        if (($filters['read'] ?? '') === 'read') $query->whereNotNull('read_at');
        if (($filters['read'] ?? '') === 'unread') $query->whereNull('read_at');
        return view('admin.package-requests.index', ['requests' => $query->paginate(20)->withQueryString(), 'packages' => SubscriptionPackage::orderBy('name')->get(), 'filters' => $filters]);
    }

    public function show(Request $request, PackageRequest $packageRequest)
    {
        if ($request->user()->can('package_requests.update') && ! $packageRequest->read_at) {
            $packageRequest->forceFill(['read_at' => now()])->save();
        }
        $packageRequest->load(['user.organizer', 'requestedPackage', 'subscription.package', 'reviewer']);
        return view('admin.package-requests.show', ['record' => $packageRequest, 'packages' => SubscriptionPackage::where('is_active', true)->orderBy('name')->get(), 'existingSubscription' => $packageRequest->user?->subscriptions()->effective()->with('package')->latest('id')->first()]);
    }

    public function read(Request $request, PackageRequest $packageRequest)
    {
        $data = $request->validate(['read' => ['required', 'boolean']]);
        $packageRequest->forceFill(['read_at' => $data['read'] ? now() : null])->save();
        return $data['read'] ? back()->with('success', 'Read state updated.') : redirect()->route('admin.package-requests.index')->with('success', 'Request marked unread.');
    }

    public function approve(Request $request, PackageRequest $packageRequest, SubscriptionAssignmentService $service)
    {
        $data = $request->validate(['subscription_package_id' => ['required', 'integer', Rule::exists('subscription_packages', 'id')->where('is_active', true)], 'replace_existing' => ['sometimes', 'boolean']]);
        if (! $packageRequest->user) throw ValidationException::withMessages(['user' => 'The requested account is unavailable.']);
        $service->assign($packageRequest->user, $data['subscription_package_id'], $request->user(), $data['replace_existing'] ?? false, $packageRequest->id, true);
        return redirect()->route('admin.package-requests.show', $packageRequest)->with('success', 'Request approved and package assigned.');
    }

    public function reject(Request $request, PackageRequest $packageRequest, PackageRequestReviewService $service)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:2000']]);
        $service->reject($packageRequest, $request->user(), $data['reason']);
        return redirect()->route('admin.package-requests.show', $packageRequest)->with('success', 'Request rejected.');
    }
}
