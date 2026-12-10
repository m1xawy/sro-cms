<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Voucher;
use Illuminate\Http\Request;

class VoucherController extends Controller
{
    public function index()
    {
        $data = Voucher::with('user')->paginate(20);

        return view('admin.vouchers.index', compact('data'));
    }

    public function create()
    {
        return view('admin.vouchers.create');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'amount' => 'required|integer|min:1',
            'type' => 'required|integer',
            'valid_date' => 'nullable|date',
        ]);

        do {
            $code = strtoupper(implode('-', str_split(bin2hex(random_bytes(10)), 5)));
        } while (Voucher::where('code', $code)->exists());

        Voucher::create([
            'code' => $code,
            'amount' => $validated['amount'],
            'type' => $validated['type'],
            'valid_date' => $validated['valid_date'] ?? null,
            'status' => Voucher::STATUS_UNUSED,
        ]);

        return redirect()->route('admin.vouchers.index')->with('success', 'Voucher created successfully!');
    }

    public function toggle(Voucher $voucher)
    {
        if ($voucher->status === Voucher::STATUS_USED) {
            return redirect()->back()->with('error', 'Cannot toggle a used voucher.');
        }

        $voucher->update([
            'status' => $voucher->status === Voucher::STATUS_UNUSED
                ? Voucher::STATUS_DISABLED
                : Voucher::STATUS_UNUSED,
        ]);

        $action = $voucher->status === Voucher::STATUS_UNUSED ? 'enabled' : 'disabled';

        return redirect()->back()->with('success', "Voucher {$action} successfully!");
    }
}
