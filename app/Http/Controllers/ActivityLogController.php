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

        $labels = [
            'login' => 'Masuk ke sistem',
            'logout' => 'Keluar dari sistem',
            'login_failed' => 'Gagal masuk',
            'order_created' => 'Buat pesanan baru',
            'order_paid' => 'Pembayaran pesanan',
            'order_void' => 'Pesanan dibatalkan',
            'order_reprint' => 'Cetak ulang struk',
            'menu_created' => 'Menu baru ditambahkan',
            'menu_updated' => 'Menu diubah',
            'menu_deleted' => 'Menu dihapus',
            'category_created' => 'Kategori baru',
            'category_updated' => 'Kategori diubah',
            'category_deleted' => 'Kategori dihapus',
            'printer_routing' => 'Pengaturan printer',
            'printer_test' => 'Uji cetak printer',
            'print_requeue' => 'Cetak ulang antrean',
            'shift_opened' => 'Buka shift',
            'shift_closed' => 'Tutup shift',
            'cashier_created' => 'Akun kasir baru',
            'cashier_updated' => 'Akun kasir diubah',
            'cashier_toggled' => 'Status akun kasir diubah',
            'cashier_deleted' => 'Akun kasir dihapus',
            'reservation_created' => 'Reservasi baru',
            'reservation_updated' => 'Reservasi diubah',
            'reservation_deleted' => 'Reservasi dihapus',
        ];

        $actionOptions = $actions
            ->mapWithKeys(fn ($action) => [$action => $labels[$action] ?? ucwords(str_replace('_', ' ', $action))]);

        $users = User::orderBy('name')->get();

        return view('activity.index', compact('logs', 'actions', 'actionOptions', 'users', 'filters'));
    }
}
