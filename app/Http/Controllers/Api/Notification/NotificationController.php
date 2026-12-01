<?php

namespace App\Http\Controllers\Api\Notification;

use App\Http\Controllers\Controller;
use App\Http\Requests\Notification\ListNotificationsRequest;
use App\Http\Resources\Notification\DatabaseNotificationResource;
use App\Http\Resources\PaginationResource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;

class NotificationController extends Controller
{
    public function index(ListNotificationsRequest $request)
    {
        $query = $request->user()->notifications()
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if ($request->boolean('unread')) {
            $query->whereNull('read_at');
        }

        $notifications = $query->paginate((int) $request->validated('per_page', 15));
        $data = (new PaginationResource($notifications, DatabaseNotificationResource::class))->resolve($request);

        return Response::successResponse($data, 'Notifications retrieved successfully');
    }

    public function unreadCount(Request $request)
    {
        return Response::successResponse([
            'count' => $request->user()->notifications()->whereNull('read_at')->count(),
        ], 'Unread notification count retrieved successfully');
    }

    public function markRead(Request $request, string $id)
    {
        $notification = $request->user()->notifications()->whereKey($id)->firstOrFail();
        if ($notification->read_at === null) {
            $notification->forceFill(['read_at' => now()])->save();
        }

        return Response::successResponse(
            (new DatabaseNotificationResource($notification->fresh()))->resolve($request),
            'Notification marked as read successfully',
        );
    }

    public function markAllRead(Request $request)
    {
        $now = now();
        $updated = $request->user()->notifications()
            ->whereNull('read_at')
            ->update(['read_at' => $now, 'updated_at' => $now]);

        return Response::successResponse(['updated' => $updated], 'All notifications marked as read successfully');
    }
}
