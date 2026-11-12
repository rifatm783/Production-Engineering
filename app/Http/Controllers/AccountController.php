<?php

namespace App\Http\Controllers;

use App\Models\AccountApproval;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Persetujuan akun Operator. Hanya dapat diakses Admin/Supervisor. */
class AccountController extends Controller
{
    public function index(Request $request): View
    {
        $status = $request->input('status', User::STATUS_PENDING);
        if (! array_key_exists($status, User::STATUS_LABELS)) {
            $status = User::STATUS_PENDING;
        }

        $counts = User::where('role', User::ROLE_OPERATOR)
            ->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return view('accounts.index', [
            'status' => $status,
            'counts' => $counts,
            'users' => User::where('role', User::ROLE_OPERATOR)->where('status', $status)
                ->orderBy('created_at')->paginate(15, ['*'], 'akun')->withQueryString(),
            'approvals' => AccountApproval::with(['user', 'approver'])->latest('approval_date')
                ->paginate(10, ['*'], 'riwayat')->withQueryString(),
        ]);
    }

    public function approve(Request $request, User $user): RedirectResponse
    {
        $this->ensureReviewable($user);

        DB::transaction(function () use ($request, $user) {
            $user->update(['status' => User::STATUS_ACTIVE]);
            AccountApproval::create([
                'user_id' => $user->id,
                'approved_by' => $request->user()->id,
                'approval_status' => AccountApproval::APPROVED,
                'approval_date' => now(),
                'notes' => $request->input('notes'),
            ]);
            ActivityLogger::log('account.approve', "Menyetujui akun Operator {$user->name} ({$user->username}).", $user);
        });

        return back()->with('success', "Akun {$user->username} disetujui dan sudah dapat login.");
    }

    public function reject(Request $request, User $user): RedirectResponse
    {
        $this->ensureReviewable($user);
        $data = $request->validate(['notes' => ['required', 'string', 'max:500']], [
            'notes.required' => 'Alasan penolakan wajib diisi.',
        ]);

        DB::transaction(function () use ($request, $user, $data) {
            $user->update(['status' => User::STATUS_REJECTED]);
            AccountApproval::create([
                'user_id' => $user->id,
                'approved_by' => $request->user()->id,
                'approval_status' => AccountApproval::REJECTED,
                'approval_date' => now(),
                'notes' => $data['notes'],
            ]);
            ActivityLogger::log('account.reject', "Menolak akun Operator {$user->name} ({$user->username}): {$data['notes']}", $user);
        });

        return back()->with('success', "Pendaftaran {$user->username} ditolak.");
    }

    private function ensureReviewable(User $user): void
    {
        abort_unless($user->role === User::ROLE_OPERATOR && $user->status === User::STATUS_PENDING, 422,
            'Hanya akun Operator berstatus menunggu persetujuan yang dapat diproses.');
    }
}
