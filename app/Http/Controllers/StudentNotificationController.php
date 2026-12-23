<?php

namespace App\Http\Controllers;

use App\Http\Resources\StudentNotificationResource;
use App\Models\StudentNotification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class StudentNotificationController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        return StudentNotificationResource::collection($this->owned($request)->latest('event_at')->orderByDesc('id')->paginate());
    }

    public function markRead(Request $request, int $notification): StudentNotificationResource
    {
        $owned = $this->owned($request)->whereKey($notification);
        (clone $owned)->whereNull('read_at')->update(['read_at' => now()]);

        return StudentNotificationResource::make($owned->firstOrFail());
    }

    /** @return Builder<StudentNotification> */
    private function owned(Request $request): Builder
    {
        return StudentNotification::query()->where('student_id', $request->user()?->getAuthIdentifier());
    }
}
