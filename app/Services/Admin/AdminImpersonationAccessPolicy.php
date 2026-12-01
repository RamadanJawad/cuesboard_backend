<?php

namespace App\Services\Admin;

use Illuminate\Http\Request;

/**
 * Defines which existing Organizer workspace API route families may run with
 * a validated Admin impersonation token. Authorization inside each controller
 * and service remains responsible for ownership and domain rules.
 */
class AdminImpersonationAccessPolicy
{
    public function allows(Request $request): bool
    {
        $path = ltrim($request->path(), '/');
        $method = strtoupper($request->method());

        if ($path === 'api/admin/impersonation/exit') {
            return $method === 'POST';
        }

        // Organizer workspace operations are already authenticated and scoped
        // to the authenticated user's Organizer by their existing services.
        if (str_starts_with($path, 'api/organizer/')) {
            return in_array($method, ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'], true);
        }

        if ($path === 'api/organizer-profile') {
            return in_array($method, ['GET', 'PUT'], true);
        }

        // The Organizer workspace uses these endpoints for competition
        // creation/editing, public detail reads, and document management.
        if ($path === 'api/competitions') {
            return in_array($method, ['GET', 'POST'], true);
        }

        if (preg_match('#^api/competitions/\d+$#D', $path) === 1) {
            return in_array($method, ['GET', 'PATCH', 'DELETE'], true);
        }

        if (preg_match('#^api/competitions/\d+/documents$#D', $path) === 1) {
            return in_array($method, ['GET', 'POST'], true);
        }

        if (preg_match('#^api/competitions/\d+/documents/\d+$#D', $path) === 1) {
            return $method === 'DELETE';
        }

        // Venues are an Organizer-owned resource managed by VenueService.
        if ($path === 'api/venues') {
            return in_array($method, ['GET', 'POST'], true);
        }

        if (preg_match('#^api/venues/\d+$#D', $path) === 1) {
            return in_array($method, ['GET', 'PUT', 'PATCH', 'DELETE'], true);
        }

        // Existing Organizer registration UI requests the same proof endpoint
        // as the player UI. The service separately verifies competition owner.
        if (preg_match('#^api/registrations/\d+/payment-proof$#D', $path) === 1) {
            return $method === 'GET';
        }

        // Read-only bootstrap and filter data used by the existing workspace.
        if (in_array($path, [
            'api/profile',
            'api/countries',
            'api/disciplines',
            'api/article-categories',
        ], true)) {
            return $method === 'GET';
        }

        return false;
    }

    public function isOrganizerPaymentProofRead(Request $request): bool
    {
        return strtoupper($request->method()) === 'GET'
            && preg_match('#^api/registrations/\d+/payment-proof$#D', ltrim($request->path(), '/')) === 1;
    }
}
