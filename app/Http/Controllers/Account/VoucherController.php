<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Models\Donate;
use App\Models\Error;
use App\Models\SRO\Account\TbUser;
use App\Models\Voucher;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class VoucherController extends Controller
{
    public function index(Request $request)
    {
        $data = Voucher::getUserVoucher($request->user()->jid);

        return view('account.voucher.index', [
            'data' => $data,
        ]);
    }

    public function redeem(Request $request)
    {
        $request->validate([
            'voucher_code' => 'required|string|max:50',
        ]);

        $code = strtoupper(trim($request->voucher_code));
        $user = $request->user();

        // The voucher row is locked and every guard re-checked inside the
        // transaction, so two simultaneous requests cannot both redeem it.
        try {
            DB::transaction(function () use ($code, $user) {
                $voucher = Voucher::where('code', $code)->lockForUpdate()->first();

                if (! $voucher) {
                    throw new \RuntimeException('Invalid voucher code.');
                }

                if ($voucher->jid === $user->jid) {
                    throw new \RuntimeException('You have already redeemed this voucher.');
                }

                if ($voucher->status === Voucher::STATUS_DISABLED) {
                    throw new \RuntimeException('Invalid voucher code.');
                }

                if ($voucher->status === Voucher::STATUS_USED) {
                    throw new \RuntimeException('This voucher has already been used.');
                }

                if ($voucher->valid_date?->isPast()) {
                    throw new \RuntimeException('This voucher has expired.');
                }

                TbUser::updateSilk($user->tbUser?->JID, $voucher->type, $voucher->amount);

                Donate::log([
                    'method' => 'Voucher',
                    'value' => $voucher->amount,
                    'jid' => $user->jid,
                ]);

                $voucher->update(['jid' => $user->jid, 'status' => Voucher::STATUS_USED]);
            });
        } catch (\RuntimeException $e) {
            Error::log(['subject' => 'voucher redeem', 'message' => $e->getMessage().' | Code: '.$code.' | User ID: '.$user->jid.' | IP: '.$request->ip(), 'jid' => $user->jid, 'ip' => $request->ip()]);

            return redirect()->back()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            Error::log(['subject' => 'voucher redeem', 'message' => 'Failed to redeem voucher: '.$e->getMessage().' | Code: '.$code.' | User ID: '.$user->jid.' | IP: '.$request->ip(), 'jid' => $user->jid, 'ip' => $request->ip()]);

            throw $e;
        }

        return redirect()->back()->with('success', 'Voucher redeemed successfully!');
    }
}
