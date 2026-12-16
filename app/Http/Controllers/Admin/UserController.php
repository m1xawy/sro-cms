<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Donate;
use App\Models\SRO\Account\TbUser;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class UserController extends Controller
{
    public function index(Request $request)
    {
        $data = TbUser::query()
            ->when($request->filled('search'), function ($q) use ($request) {
                $search = substr($request->search, 0, 25);
                $q->where('StrUserID', 'like', "%{$search}%");
            })
            ->paginate(20);

        return view('admin.users.index', compact('data'));
    }

    public function view(TbUser $user)
    {
        $localUser = User::where('jid', $user->JID)->first();
        $donationLogs = $localUser?->donates()->latest()->take(10)->get() ?? collect();

        return view('admin.users.view', [
            'data' => $user,
            'donationLogs' => $donationLogs,
        ]);
    }

    public function update()
    {
        abort(501, 'Not implemented yet.');
    }

    public function addSilk(Request $request, TbUser $user)
    {
        $validated = $request->validate([
            'type' => 'required',
            'amount' => 'required|numeric',
        ]);

        $localUser = User::where('jid', $user->JID)->first();

        DB::transaction(function () use ($validated, $user, $localUser) {
            TbUser::updateSilk($user->JID, $validated['type'], $validated['amount']);

            Donate::log([
                'method' => 'AdminPanel',
                'type' => $validated['type'],
                'value' => $validated['amount'],
                'jid' => $localUser?->jid,
            ]);
        });

        return back()->with('success', 'Silk have been Sent!');
    }

    public function block(Request $request, TbUser $user)
    {
        $validated = $request->validate([
            'reason' => 'required|string',
            'duration' => 'required|integer|min:1',
            'custom_reason' => 'nullable|string',
        ]);

        $user->blockAccount($validated['reason'], $validated['duration'], $validated['custom_reason'] ?? null);

        return back()->with('success', 'The account has been successfully suspended.');
    }

    public function unblock(Request $request, TbUser $user)
    {
        if ($user->unblockAccount()) {
            return back()->with('success', 'The account has been successfully unblocked.');
        }

        return back()->with('error', 'No active block found.');
    }

    public function changePassword(Request $request, TbUser $user)
    {
        $validated = $request->validate([
            'password' => 'required|min:6',
        ]);

        $userModel = User::where('jid', $user->JID)->first();
        if (! $userModel) {
            return back()->with('error', 'User account not found.');
        }

        $userModel->update(['password' => $validated['password']]);

        $user->updatePassword($validated['password']);

        return back()->with('success', 'Password has been changed successfully.');
    }

    public function changeEmail(Request $request, TbUser $user)
    {
        $userModel = User::where('jid', $user->JID)->first();
        if (! $userModel) {
            return back()->with('error', 'User account not found.');
        }

        $validated = $request->validate([
            'email' => 'required|email|unique:users,email,'.$userModel->id,
        ]);

        $userModel->email = $validated['email'];
        $userModel->email_verified_at = null;
        $userModel->save();

        $user->updateEmail($validated['email']);

        return back()->with('success', 'Email has been changed successfully.');
    }
}
