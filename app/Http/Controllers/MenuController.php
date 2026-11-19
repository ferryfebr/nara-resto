<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\MenuItem;
use App\Models\Printer;
use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MenuController extends Controller
{
    public function index(): View
    {
        $categories = Category::with(['printer', 'menuItems' => fn ($q) => $q->orderBy('name'), 'menuItems.variants'])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $printers = Printer::orderBy('name')->get();
        $soldOut = MenuItem::where('is_available', false)->count();

        return view('menu.index', compact('categories', 'printers', 'soldOut'));
    }

    public function storeCategory(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'printer_id' => ['nullable', 'integer', 'exists:printers,id'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
        ]);

        $category = Category::create([
            'name' => $data['name'],
            'printer_id' => $data['printer_id'] ?? null,
            'sort_order' => $data['sort_order'] ?? 0,
            'is_active' => true,
        ]);

        ActivityLogger::log('category_created', 'Kategori '.$category->name.' ditambahkan', $category);

        return back()->with('success', 'Kategori ditambahkan.');
    }

    public function storeItem(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'name' => ['required', 'string', 'max:80'],
            'price' => ['required', 'integer', 'min:0', 'max:100000000'],
            'variants' => ['nullable', 'array'],
            'variants.*.name' => ['required_with:variants', 'string', 'max:40'],
            'variants.*.price' => ['required_with:variants', 'integer', 'min:0', 'max:100000000'],
        ]);

        $item = MenuItem::create([
            'category_id' => $data['category_id'],
            'name' => $data['name'],
            'price' => $data['price'],
            'is_available' => true,
        ]);

        foreach ($data['variants'] ?? [] as $variant) {
            if (trim((string) $variant['name']) === '') {
                continue;
            }
            $item->variants()->create([
                'name' => $variant['name'],
                'price' => $variant['price'],
                'is_available' => true,
            ]);
        }

        ActivityLogger::log('menu_created', 'Menu '.$item->name.' ditambahkan', $item, ['price' => $item->price]);

        return back()->with('success', 'Menu ditambahkan.');
    }

    public function update(Request $request, MenuItem $item): RedirectResponse
    {
        $data = $request->validate([
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'name' => ['required', 'string', 'max:80'],
            'price' => ['required', 'integer', 'min:0', 'max:100000000'],
        ]);

        $old = ['name' => $item->name, 'price' => $item->price, 'category_id' => $item->category_id];
        $item->update($data);

        ActivityLogger::log('menu_updated', 'Menu '.$item->name.' diperbarui', $item, ['old' => $old, 'new' => $data]);

        return back()->with('success', 'Menu diperbarui.');
    }

    public function toggle(MenuItem $item): RedirectResponse
    {
        $item->update(['is_available' => ! $item->is_available]);

        return back()->with('success', "Status {$item->name} diperbarui.");
    }

    public function destroy(MenuItem $item): RedirectResponse
    {
        $name = $item->name;
        $item->delete();

        ActivityLogger::log('menu_deleted', 'Menu '.$name.' dihapus', $item);

        return back()->with('success', "Menu {$name} dihapus.");
    }
}
