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

        $hasHistory = [];
        foreach (User::where('role', User::ROLE_OPERATOR)->where('status', $status)->get() as $u) {
            $hasHistory[$u->id] = $u->hasDataHistory();
        }

        return view('accounts.index', [
            'hasHistory' => $hasHistory,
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

    /** Menonaktifkan akun Operator aktif (langsung tidak bisa login). */
    public function deactivate(Request $request, User $user): RedirectResponse
    {
        $this->ensureOperator($user);
        abort_unless($user->status === User::STATUS_ACTIVE, 422, 'Hanya akun aktif yang dapat dinonaktifkan.');
        $data = $request->validate(['notes' => ['required', 'string', 'max:500']], [
            'notes.required' => 'Alasan menonaktifkan akun wajib diisi.',
        ]);

        $user->update(['status' => User::STATUS_INACTIVE]);
        DB::table('sessions')->where('user_id', $user->id)->delete();
        ActivityLogger::log('account.deactivate', "Menonaktifkan akun {$user->name} ({$user->username}): {$data['notes']}", $user);

        return back()->with('success', "Akun {$user->username} dinonaktifkan dan tidak dapat login lagi.");
    }

    /** Mengaktifkan kembali akun yang dinonaktifkan. */
    public function activate(User $user): RedirectResponse
    {
        $this->ensureOperator($user);
        abort_unless($user->status === User::STATUS_INACTIVE, 422, 'Hanya akun nonaktif yang dapat diaktifkan kembali.');

        $user->update(['status' => User::STATUS_ACTIVE]);
        ActivityLogger::log('account.activate', "Mengaktifkan kembali akun {$user->name} ({$user->username}).", $user);

        return back()->with('success', "Akun {$user->username} aktif kembali.");
    }

    /**
     * Menghapus permanen akun yang janggal. Hanya untuk akun yang belum
     * pernah mencatat data; akun yang sudah punya riwayat cukup dinonaktifkan.
     */
    public function destroy(Request $request, User $user): RedirectResponse
    {
        $this->ensureOperator($user);
        abort_if($user->id === $request->user()->id, 422, 'Anda tidak dapat menghapus akun sendiri.');

        if ($user->hasDataHistory()) {
            return back()->with('error', "Akun {$user->username} sudah memiliki riwayat transaksi/data sehingga tidak dapat dihapus. Gunakan Nonaktifkan agar tidak bisa login, riwayatnya tetap tersimpan.");
        }

        $snapshot = $user->only(['name', 'username', 'email', 'status', 'created_at']);
        DB::transaction(function () use ($user, $snapshot) {
            AccountApproval::where('user_id', $user->id)->delete();
            DB::table('sessions')->where('user_id', $user->id)->delete();
            $user->delete();
            ActivityLogger::log('account.delete', "Menghapus permanen akun {$snapshot['name']} ({$snapshot['username']}).", null, ['before' => $snapshot]);
        });

        return back()->with('success', "Akun {$snapshot['username']} dihapus permanen.");
    }

    /**
     * Operator lupa kata sandi: Admin membuat kata sandi sementara yang
     * ditampilkan satu kali. Operator wajib menggantinya saat login.
     */
    public function resetPassword(User $user): RedirectResponse
    {
        $this->ensureOperator($user);
        abort_unless(in_array($user->status, [User::STATUS_ACTIVE, User::STATUS_INACTIVE], true), 422,
            'Kata sandi hanya dapat direset untuk akun aktif atau nonaktif.');

        $temporary = self::temporaryPassword();
        $user->forceFill(['password' => $temporary, 'must_change_password' => true, 'remember_token' => null])->save();
        DB::table('sessions')->where('user_id', $user->id)->delete();
        ActivityLogger::log('account.reset_password', "Mereset kata sandi akun {$user->name} ({$user->username}).", $user);

        return back()->with('success', "Kata sandi {$user->username} sudah direset.")
            ->with('temp_password', ['username' => $user->username, 'password' => $temporary]);
    }

    /** 10 karakter tanpa huruf/angka yang mirip (0/O, 1/l/I). */
    private static function temporaryPassword(): string
    {
        $letters = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ';
        $digits = '23456789';
        $chars = [];
        for ($i = 0; $i < 7; $i++) {
            $chars[] = $letters[random_int(0, strlen($letters) - 1)];
        }
        for ($i = 0; $i < 3; $i++) {
            $chars[] = $digits[random_int(0, strlen($digits) - 1)];
        }
        shuffle($chars);

        return implode('', $chars);
    }

    private function ensureOperator(User $user): void
    {
        abort_unless($user->role === User::ROLE_OPERATOR, 422, 'Hanya akun Operator yang dapat dikelola di halaman ini.');
    }

    private function ensureReviewable(User $user): void
    {
        abort_unless($user->role === User::ROLE_OPERATOR && $user->status === User::STATUS_PENDING, 422,
            'Hanya akun Operator berstatus menunggu persetujuan yang dapat diproses.');
    }
}
