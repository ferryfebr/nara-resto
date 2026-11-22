<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Models\Shift;
use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ShiftController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $active = $user->activeShift();

        $historyQuery = Shift::query()->with('user');

        if ($user->isOwner()) {
            $cashiers = \App\Models\User::where('role', 'kasir')->orderBy('name')->get();
            $historyQuery->when(
                $request->integer('user_id'),
                fn ($q, $userId) => $q->where('user_id', $userId)
            );
        } else {
            $cashiers = collect();
            $historyQuery->where('user_id', $user->id);
        }

        $history = $historyQuery->latest('opened_at')->paginate(15)->withQueryString();

        $cashIn = 0;
        if ($active) {
            $cashIn = (int) Payment::query()
                ->join('orders', 'orders.id', '=', 'payments.order_id')
                ->where('orders.shift_id', $active->id)
                ->where('orders.status', 'paid')
                ->where('payments.method', 'cash')
                ->sum('payments.amount');
        }

        return view('shift.index', compact('active', 'history', 'cashIn', 'cashiers'));
    }

    public function open(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'opening_cash' => ['required', 'integer', 'min:0', 'max:100000000'],
        ]);

        if ($request->user()->activeShift()) {
            return back()->withErrors(['shift' => 'Masih ada shift aktif. Tutup dulu shift sebelumnya.']);
        }

        Shift::create([
            'user_id' => $request->user()->id,
            'opening_cash' => $data['opening_cash'],
            'opened_at' => now(),
        ]);

        ActivityLogger::log('shift_opened', 'Shift dibuka dengan modal Rp'.number_format($data['opening_cash'], 0, ',', '.'));

        return back()->with('success', 'Shift dibuka.');
    }

    public function close(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'closing_cash' => ['required', 'integer', 'min:0', 'max:100000000'],
        ]);

        $shift = $request->user()->activeShift();
        if (! $shift) {
            return back()->withErrors(['shift' => 'Tidak ada shift aktif.']);
        }

        $openOrders = $shift->orders()->where('status', 'open')->count();
        if ($openOrders > 0 && ! $request->user()->isOwner()) {
            return back()->withErrors(['shift' => "Masih ada {$openOrders} order terbuka. Tutup shift butuh persetujuan owner."]);
        }

        $cashIn = (int) Payment::query()
            ->join('orders', 'orders.id', '=', 'payments.order_id')
            ->where('orders.shift_id', $shift->id)
            ->where('orders.status', 'paid')
            ->where('payments.method', 'cash')
            ->sum('payments.amount');

        $expected = (int) $shift->opening_cash + $cashIn;
        $closing = (int) $data['closing_cash'];

        $shift->update([
            'expected_cash' => $expected,
            'closing_cash' => $closing,
            'variance' => $closing - $expected,
            'closed_at' => now(),
        ]);

        ActivityLogger::log('shift_closed', 'Shift ditutup. Selisih Rp'.number_format($closing - $expected, 0, ',', '.'), $shift);

        return back()->with('success', 'Shift ditutup. Selisih kas Rp'.number_format($closing - $expected, 0, ',', '.').'.');
    }
}
