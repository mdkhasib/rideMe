<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Device;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();

        return [
            'unread' => $user->unreadNotifications()->count(),
            'data' => $user->notifications()->limit(50)->get()->map(fn ($n) => ['id' => $n->id, 'read_at' => $n->read_at, 'created_at' => $n->created_at] + $n->data),
        ];
    }

    public function markRead(Request $request)
    {
        $request->user()->unreadNotifications->markAsRead();

        return response()->noContent();
    }

    /** Register the phone for push notifications. */
    public function registerDevice(Request $request)
    {
        $data = $request->validate(['platform' => ['required', 'in:android,ios,web'], 'push_token' => ['required', 'string', 'max:512']]);

        Device::updateOrCreate(['user_id' => $request->user()->id, 'push_token' => $data['push_token']], ['platform' => $data['platform']]);

        return response()->noContent();
    }
}
