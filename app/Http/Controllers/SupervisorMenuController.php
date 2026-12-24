<?php

namespace App\Http\Controllers;

use App\Models\Menu;
use App\Models\Outlet;
use App\Models\User;
use App\Models\Category;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class SupervisorMenuController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'outlet_id' => ['nullable', 'string', 'max:64'],
        ]);
        $outletIds = $this->assignedOutletIds($request->user());

        $outlets = Outlet::query()
            ->whereIn('id', $outletIds)
            ->orderBy('name')
            ->get(['id', 'name']);
        $menusQuery = Menu::query()
            ->with(['outlet', 'category'])
            ->whereIn('outlet_id', $outletIds);

        if (! empty($filters['outlet_id'])) {
            $menusQuery->where('outlet_id', $filters['outlet_id']);
        }

        if (! empty($filters['search'])) {
            $search = $filters['search'];
            $menusQuery->where(function ($query) use ($search) {
                $query->where('name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        return view('operations.menu-catalog', [
            'menus' => $menusQuery->latest()->paginate(12)->withQueryString(),
            'outlets' => $outlets,
            'categories' => Category::query()
                ->whereIn('outlet_id', $outletIds)
                ->orderBy('name')
                ->get(['id', 'outlet_id', 'name']),
            'filters' => $filters,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $outletIds = $this->assignedOutletIds($request->user());
        $data = $request->validate($this->menuRules($request, $outletIds));
        $imagePath = $this->storeImage($request);

        unset($data['image']);
        $data['image_url'] = $imagePath;
        $this->setMenuOptions($data, $request);

        Menu::create($data);

        return redirect()->route('supervisor.menus')->with('success', 'Menu berhasil ditambahkan.');
    }

    public function update(Request $request, int $menu): RedirectResponse
    {
        $outletIds = $this->assignedOutletIds($request->user());
        $menuRecord = Menu::query()
            ->whereIn('outlet_id', $outletIds)
            ->findOrFail($menu);
        $data = $request->validate($this->menuRules($request, $outletIds));
        $imagePath = $this->storeImage($request);

        unset($data['image']);
        if ($imagePath !== null) {
            $previousImage = $menuRecord->image_url;
            $data['image_url'] = $imagePath;
        }
        $this->setMenuOptions($data, $request);

        $menuRecord->update($data);

        if (isset($previousImage) && $previousImage) {
            Storage::disk('public')->delete($previousImage);
        }

        return redirect()->route('supervisor.menus')->with('success', 'Menu berhasil diperbarui.');
    }

    public function destroy(Request $request, int $menu): RedirectResponse
    {
        $outletIds = $this->assignedOutletIds($request->user());
        $menuRecord = Menu::query()
            ->whereIn('outlet_id', $outletIds)
            ->findOrFail($menu);

        $imagePath = DB::transaction(function () use ($menuRecord) {
            $lockedMenu = Menu::query()->lockForUpdate()->findOrFail($menuRecord->id);
            if (DB::table('reservation_items')->where('menu_id', $lockedMenu->id)->exists()) {
                return false;
            }

            $imagePath = $lockedMenu->image_url;
            $lockedMenu->delete();

            return $imagePath ?? '';
        });

        if ($imagePath === false) {
            return redirect()->route('supervisor.menus')
                ->with('error', 'Menu ini sudah digunakan pada reservasi dan tidak dapat dihapus. Ubah statusnya menjadi Sold Out.');
        }

        if ($imagePath !== '' && ! Storage::disk('public')->delete($imagePath)) {
            return redirect()->route('supervisor.menus')
                ->with('error', 'Menu berhasil dihapus, tetapi gambar menu gagal dihapus dari penyimpanan.');
        }

        return redirect()->route('supervisor.menus')->with('success', 'Menu berhasil dihapus.');
    }

    /**
     * @return Collection<int, string>
     */
    private function assignedOutletIds(User $user): Collection
    {
        return DB::table('spv_outlet_assignments')
            ->where('user_id', $user->id)
            ->pluck('outlet_id');
    }

    /**
     * @param Collection<int, string> $outletIds
     * @return array<string, array<int, mixed>>
     */
    private function menuRules(Request $request, Collection $outletIds): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::in(['makanan', 'minuman'])],
            'price' => ['required', 'numeric', 'min:0'],
            'is_available' => ['required', 'boolean'],
            'outlet_id' => ['required', 'string', Rule::in($outletIds->all())],
            'category_id' => [
                'required',
                'integer',
                Rule::exists('categories', 'id')->where(
                    fn (Builder $query) => $query->where('outlet_id', $request->input('outlet_id')),
                ),
            ],
            'description' => ['nullable', 'string', 'max:2000'],
            'image' => ['nullable', 'image', 'max:2048'],
        ];
    }

    private function storeImage(Request $request): ?string
    {
        if (! $request->hasFile('image')) {
            return null;
        }

        $path = $request->file('image')->store('uploads/menu', 'public');
        if (! is_string($path)) {
            throw new \RuntimeException('Gagal menyimpan gambar menu.');
        }

        return $path;
    }

    private function setMenuOptions(array &$data, Request $request): void
    {
        $data['allow_custom_note'] = $request->boolean('allow_custom_note');
        $data['allow_egg_option'] = $request->boolean('allow_egg_option');
        $data['allow_spicy_option'] = $request->boolean('allow_spicy_option');
        $data['allow_ice_sugar_level'] = $request->boolean('allow_ice_sugar_level');
    }
}
