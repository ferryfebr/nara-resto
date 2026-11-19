<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Printer;
use App\Models\PrintJob;
use App\Services\ActivityLogger;
use App\Services\PrintService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PrinterController extends Controller
{
    public function __construct(private readonly PrintService $print) {}

    public function index(): View
    {
        $printers = Printer::withCount('categories')->orderByDesc('is_backup')->orderBy('name')->get();
        $categories = Category::with('printer')->orderBy('sort_order')->orderBy('name')->get();
        $jobs = PrintJob::with(['printer', 'order'])->latest()->limit(20)->get();

        return view('printers.index', compact('printers', 'categories', 'jobs'));
    }

    public function updateCategory(Request $request, Category $category): RedirectResponse
    {
        $data = $request->validate([
            'printer_id' => ['nullable', 'integer', 'exists:printers,id'],
        ]);

        $category->update(['printer_id' => $data['printer_id'] ?? null]);

        ActivityLogger::log('printer_routing', 'Routing kategori '.$category->name.' diperbarui', $category, ['printer_id' => $category->printer_id]);

        return back()->with('success', "Routing kategori {$category->name} diperbarui.");
    }

    public function testPrint(Printer $printer): RedirectResponse
    {
        $this->print->createTestJob($printer);

        ActivityLogger::log('printer_test', 'Test print ke '.$printer->name, $printer);

        return back()->with('success', "Test print dikirim ke {$printer->name} (status antrean).");
    }
}
