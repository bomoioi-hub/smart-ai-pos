<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;

class AuditLogController extends Controller
{
    public function index(Request $request)
    {
        $logs = AuditLog::with('user')
            ->when($request->module, fn ($q, $v) => $q->where('module', $v))
            ->when($request->action, fn ($q, $v) => $q->where('action', $v))
            ->when($request->user_id, fn ($q, $v) => $q->where('user_id', $v))
            ->when($request->q, fn ($q, $v) => $q->where('description', 'like', "%$v%"))
            ->when($request->from, fn ($q, $v) => $q->where('created_at', '>=', $v.' 00:00:00'))
            ->when($request->to, fn ($q, $v) => $q->where('created_at', '<=', $v.' 23:59:59'))
            ->orderByDesc('id')->paginate(50)->withQueryString();

        return view('audit.index', [
            'logs' => $logs,
            'modules' => AuditLog::distinct()->orderBy('module')->pluck('module'),
            'actions' => AuditLog::distinct()->orderBy('action')->pluck('action'),
            'users' => User::withTrashed()->orderBy('name')->get(['id', 'name']),
        ]);
    }
}
