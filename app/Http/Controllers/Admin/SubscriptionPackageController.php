<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveSubscriptionPackageRequest;
use App\Http\Requests\Admin\SetSubscriptionPackageStatusRequest;
use App\Http\Requests\Admin\SubscriptionPackageIndexRequest;
use App\Models\SubscriptionPackage;
use App\Services\Admin\SubscriptionPackageService;
use App\Support\AdminNavigation;
use Illuminate\Database\QueryException;

class SubscriptionPackageController extends Controller
{
    public function index(SubscriptionPackageIndexRequest $request)
    {
        $filters = $request->validated();
        $query = SubscriptionPackage::query();

        if ($search = trim((string) ($filters['q'] ?? ''))) {
            $query->where('name', 'like', "%{$search}%");
        }
        if (isset($filters['group'])) {
            $query->where('group_key', $filters['group']);
        }
        if (($filters['status'] ?? null) !== null) {
            $query->where('is_active', $filters['status'] === 'active');
        }
        if (($filters['trial'] ?? null) !== null) {
            $query->where('is_trial', $filters['trial'] === 'trial');
        }

        return view('admin.subscription-packages.index', [
            'packages' => $query->orderBy('group_key')->orderBy('sort_order')->orderBy('id')->paginate(20)->withQueryString(),
            'groups' => config('subscription_packages.groups'),
            'filters' => $filters,
        ]);
    }

    public function create()
    {
        return view('admin.subscription-packages.create', [
            'groups' => config('subscription_packages.groups'),
            'durationUnits' => config('subscription_packages.duration_units'),
            'playerLimitOptions' => config('subscription_packages.max_players_per_competition_options'),
        ]);
    }

    public function store(SaveSubscriptionPackageRequest $request, SubscriptionPackageService $service)
    {
        try {
            $package = $service->create($request->validated(), $request->user());
        } catch (QueryException $exception) {
            report($exception);

            return back()->withInput()->with('error', 'The package could not be created. Check the package details and try again.');
        }

        return redirect()->to(AdminNavigation::safeReturnTo($request, $request->input('return_to'), 'admin.subscription-packages.create') ?? route('admin.subscription-packages.index'))
            ->with('success', "{$package->name} was created.");
    }

    public function edit(SubscriptionPackage $package)
    {
        return view('admin.subscription-packages.edit', [
            'package' => $package,
            'groups' => config('subscription_packages.groups'),
            'durationUnits' => config('subscription_packages.duration_units'),
            'playerLimitOptions' => config('subscription_packages.max_players_per_competition_options'),
        ]);
    }

    public function update(SaveSubscriptionPackageRequest $request, SubscriptionPackage $package, SubscriptionPackageService $service)
    {
        try {
            $updated = $service->update($package, $request->validated(), $request->user());
        } catch (QueryException $exception) {
            report($exception);

            return back()->withInput()->with('error', 'The package could not be updated. Check the package details and try again.');
        }

        return redirect()->to(AdminNavigation::safeReturnTo($request, $request->input('return_to'), 'admin.subscription-packages.edit') ?? route('admin.subscription-packages.index'))
            ->with('success', "{$updated->name} was updated.");
    }

    public function setStatus(SetSubscriptionPackageStatusRequest $request, SubscriptionPackage $package, SubscriptionPackageService $service)
    {
        $active = $request->validated('is_active');
        $updated = $service->setActive($package, (bool) $active, $request->user());

        return back()->with('success', $updated->name.($updated->is_active ? ' was activated.' : ' was deactivated.'));
    }

    public function destroy(SubscriptionPackage $package, SubscriptionPackageService $service)
    {
        try {
            $deleted = $service->delete($package, request()->user());
        } catch (QueryException $exception) {
            report($exception);

            return back()->with('error', 'The package could not be deleted because of a database error.');
        }

        if (! $deleted) {
            return back()->with('error', 'This package is referenced by other records and cannot be deleted. Deactivate it instead.');
        }

        return back()->with('success', 'Package deleted.');
    }
}
