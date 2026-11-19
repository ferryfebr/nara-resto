<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ActivityLogController extends Controller
{
    public function index(Request $request): View
    {
        $filters = [
            'action' => $request->query('action'),
            'user_id' => $request->query('user_id'),
            'from' => $request->date('from')?->format('Y-m-d'),
            'to' => $request->date('to')?->format('Y-m-d'),
        ];

        $logs = ActivityLog::query()
            ->with('user')
            ->when($filters['action'], fn ($q) => $q->where('action', $filters['action']))
            ->when($filters['user_id'], fn ($q) => $q->where('user_id', $filters['user_id']))
            ->when($filters['from'], fn ($q) => $q->where('created_at', '>=', $filters['from'].' 00:00:00'))
            ->when($filters['to'], fn ($q) => $q->where('created_at', '<=', $filters['to'].' 23:59:59'))
            ->latest('created_at')
            ->paginate(30)
            ->withQueryString();

        $actions = ActivityLog::query()->distinct()->orderBy('action')->pluck('action');
        $users = User::orderBy('name')->get();

        return view('activity.index', compact('logs', 'actions', 'users', 'filters'));
    }
}
