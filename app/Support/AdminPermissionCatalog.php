<?php

namespace App\Support;

final class AdminPermissionCatalog
{
    /**
     * Stable keys intentionally limited to capabilities implemented by CueArena's Admin routes.
     * Keys are grouped by the module that owns the operation.
     *
     * @return array<string, array{module:string,label:string,description:string}>
     */
    public static function all(): array
    {
        return [
            'dashboard.view' => ['module' => 'Dashboard', 'label' => 'View dashboard', 'description' => 'View platform overview and aggregate operational summaries.'],
            'users.view' => ['module' => 'Users', 'label' => 'View users', 'description' => 'Browse user accounts and user history.'],
            'users.create' => ['module' => 'Users', 'label' => 'Create users', 'description' => 'Create user accounts and linked Player or Organizer profiles.'],
            'users.update' => ['module' => 'Users', 'label' => 'Update users', 'description' => 'Edit non-administrative user account details.'],
            'users.change_status' => ['module' => 'Users', 'label' => 'Change user status', 'description' => 'Block or restore non-administrative user accounts.'],
            'users.delete' => ['module' => 'Users', 'label' => 'Delete users', 'description' => 'Soft-delete non-administrative user accounts.'],
            'players.view' => ['module' => 'Players', 'label' => 'View players', 'description' => 'Browse Player profiles and profile history.'],
            'players.update' => ['module' => 'Players', 'label' => 'Update players', 'description' => 'Edit Player profile data.'],
            'players.verify' => ['module' => 'Players', 'label' => 'Verify players', 'description' => 'Verify or remove verification from Player profiles.'],
            'players.change_status' => ['module' => 'Players', 'label' => 'Change Player access', 'description' => 'Block or restore Player access.'],
            'players.delete' => ['module' => 'Players', 'label' => 'Delete players', 'description' => 'Soft-delete Player profiles.'],
            'organizers.view' => ['module' => 'Organizers', 'label' => 'View organizers', 'description' => 'Browse Organizer profiles, competitions, and venues.'],
            'organizers.update' => ['module' => 'Organizers', 'label' => 'Update organizers', 'description' => 'Edit Organizer profile data.'],
            'organizers.change_status' => ['module' => 'Organizers', 'label' => 'Change Organizer access', 'description' => 'Block or restore Organizer workspace access.'],
            'organizers.delete' => ['module' => 'Organizers', 'label' => 'Archive organizers', 'description' => 'Soft-delete Organizer profiles.'],
            'organizers.impersonate' => ['module' => 'Organizers', 'label' => 'Manage as organizer', 'description' => 'Start or revoke a protected Admin-to-Organizer session.'],
            'competitions.view' => ['module' => 'Competitions', 'label' => 'View competitions', 'description' => 'Browse Competition and League records and details.'],
            'competitions.delete' => ['module' => 'Competitions', 'label' => 'Delete competitions', 'description' => 'Delete eligible Competition records without match or registration history.'],
            'subscription_packages.view' => ['module' => 'Subscription Packages', 'label' => 'View packages', 'description' => 'Browse package definitions.'],
            'subscription_packages.create' => ['module' => 'Subscription Packages', 'label' => 'Create packages', 'description' => 'Create subscription package definitions.'],
            'subscription_packages.update' => ['module' => 'Subscription Packages', 'label' => 'Update packages', 'description' => 'Edit subscription package definitions.'],
            'subscription_packages.change_status' => ['module' => 'Subscription Packages', 'label' => 'Change package status', 'description' => 'Activate or deactivate subscription packages.'],
            'subscription_packages.delete' => ['module' => 'Subscription Packages', 'label' => 'Delete packages', 'description' => 'Delete package definitions that are not referenced.'],
            'package_requests.view' => ['module' => 'Package Requests', 'label' => 'View package requests', 'description' => 'Browse package requests and their details.'],
            'package_requests.update' => ['module' => 'Package Requests', 'label' => 'Manage package requests', 'description' => 'Manage read state and review package requests. Assigning a package also requires Assign packages.'],
            'subscriptions.assign' => ['module' => 'Subscriptions', 'label' => 'Assign packages', 'description' => 'Review requests and assign subscriptions.'],
            'subscriptions.view' => ['module' => 'Subscriptions', 'label' => 'View subscription records', 'description' => 'View recent subscription records, stored price snapshots, and account-level subscription states.'],
            'content.view' => ['module' => 'Content', 'label' => 'View content', 'description' => 'View editorial submissions, categories, and content records.'],
            'content.articles.moderate' => ['module' => 'Content', 'label' => 'Moderate articles', 'description' => 'Approve or reject submitted articles.'],
            'content.articles.feature' => ['module' => 'Content', 'label' => 'Feature articles', 'description' => 'Feature or unfeature approved articles.'],
            'content.articles.delete' => ['module' => 'Content', 'label' => 'Delete articles', 'description' => 'Soft-delete article records.'],
            'content.categories.create' => ['module' => 'Content', 'label' => 'Create categories', 'description' => 'Create article categories.'],
            'content.categories.update' => ['module' => 'Content', 'label' => 'Update categories', 'description' => 'Edit or deactivate article categories.'],
            'content.categories.delete' => ['module' => 'Content', 'label' => 'Delete categories', 'description' => 'Delete unused article categories.'],
            'venues.delete' => ['module' => 'Venues', 'label' => 'Archive venues', 'description' => 'Archive venue records that have no Competition or Match links.'],
            'roles.view' => ['module' => 'Roles', 'label' => 'View roles', 'description' => 'View Management roles, permissions, and role assignments.'],
            'roles.create' => ['module' => 'Roles', 'label' => 'Create roles', 'description' => 'Create roles for Management accounts.'],
            'roles.update' => ['module' => 'Roles', 'label' => 'Update roles', 'description' => 'Edit permissions assigned to Management roles.'],
            'roles.delete' => ['module' => 'Roles', 'label' => 'Delete roles', 'description' => 'Delete eligible custom roles not assigned to Management accounts.'],
            'roles.assign' => ['module' => 'Roles', 'label' => 'Assign roles', 'description' => 'Assign or remove roles on Management accounts.'],
        ];
    }

    /** @return array<string, array<string, array{label:string,description:string}>> */
    public static function grouped(): array
    {
        $groups = [];
        foreach (self::all() as $key => $permission) {
            $groups[$permission['module']][$key] = [
                'label' => $permission['label'],
                'description' => $permission['description'],
            ];
        }

        return $groups;
    }
}
