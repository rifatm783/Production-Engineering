<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AuditTrailController extends Controller
{
    public function __invoke(Request $request): View
    {
        $filters = $request->validate([
            'user' => ['nullable', 'integer'],
            'activity' => ['nullable', 'string', 'max:100'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $logs = ActivityLog::with('user')
            ->when($filters['user'] ?? null, fn ($q, $v) => $q->where('user_id', $v))
            ->when($filters['activity'] ?? null, fn ($q, $v) => $q->where('activity', 'like', $v.'%'))
            ->when($filters['from'] ?? null, fn ($q, $v) => $q->whereDate('created_at', '>=', $v))
            ->when($filters['to'] ?? null, fn ($q, $v) => $q->whereDate('created_at', '<=', $v))
            ->latest('id')
            ->paginate(25)->withQueryString();

        return view('audit.index', [
            'logs' => $logs,
            'filters' => $filters,
            'users' => User::orderBy('name')->get(['id', 'name', 'username']),
            'groups' => [
                'auth' => 'Login/Logout', 'account' => 'Akun', 'spare_part' => 'Master spare part',
                'incoming' => 'Barang masuk', 'outgoing' => 'Barang keluar', 'parameter' => 'SS & ROP', 'report' => 'Laporan',
                'opname' => 'Stock opname', 'profile' => 'Profil', 'inventory' => 'Reset data', 'upload' => 'Berkas unggahan', 'setting' => 'Pengaturan', 'die' => 'Preventive die',
            ],
        ]);
    }
}
