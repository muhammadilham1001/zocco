<?php

namespace App\Http\Controllers;

use App\Models\BeanCategory;
use App\Models\CoffeeBean;
use App\Models\Merchandise;
use App\Models\Outlet;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class OperationsProductController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'tab' => ['nullable', Rule::in(['beans', 'merchandise'])],
        ]);
        $outlets = $this->availableOutlets($request->user());
        $outletIds = $outlets->modelKeys();
        $beans = CoffeeBean::query()
            ->with('outlets')
            ->when($filters['search'] ?? null, function ($query, string $search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('origin', 'like', "%{$search}%")
                        ->orWhere('category', 'like', "%{$search}%");
                });
            })
            ->orderBy('name')
            ->paginate(12)
            ->withQueryString();
        $merchandisesQuery = Merchandise::query()
            ->with('outlets')
            ->when($request->user()->role === User::ROLE_SUPERVISOR, function ($query) use ($outletIds): void {
                $query->whereHas('outlets', fn ($outletQuery) => $outletQuery->whereIn('outlets.id', $outletIds));
            })
            ->when($filters['search'] ?? null, function ($query, string $search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('category', 'like', "%{$search}%");
                });
            })
            ->orderBy('name');

        $merchandises = $merchandisesQuery->paginate(12, ['*'], 'merchandise_page')->withQueryString();
        $merchandises->getCollection()->each(function (Merchandise $merchandise) use ($outletIds): void {
            $managedOutlet = $merchandise->outlets->first(
                fn (Outlet $outlet) => in_array($outlet->id, $outletIds, true),
            );
            $merchandise->setAttribute('managed_outlet_id', $managedOutlet?->id);
            $merchandise->setAttribute('managed_stock_unit', $managedOutlet?->pivot->stock_unit);
        });

        return view('operations.beans', [
            'beans' => $beans,
            'beanCategories' => BeanCategory::query()->withCount('beans')->orderBy('name')->get(),
            'merchandises' => $merchandises,
            'outlets' => $outlets,
            'filters' => $filters,
            'activeTab' => $filters['tab'] ?? 'beans',
            'role' => $request->user()->role,
            'menu' => config('operations.navigation.'.$request->user()->role, []),
        ]);
    }

    public function storeBeanCategory(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('bean_categories', 'name')],
        ]);

        BeanCategory::create($data);

        return back()->with('success', 'Kategori beans berhasil ditambahkan.');
    }

    public function updateBeanCategory(Request $request, int $id): RedirectResponse
    {
        $category = BeanCategory::findOrFail($id);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('bean_categories', 'name')->ignore($category->id)],
        ]);

        DB::transaction(function () use ($category, $data): void {
            CoffeeBean::query()->where('category', $category->name)->update(['category' => $data['name']]);
            $category->update($data);
        });

        return back()->with('success', 'Kategori beans berhasil diperbarui.');
    }

    public function destroyBeanCategory(int $id): RedirectResponse
    {
        $category = BeanCategory::findOrFail($id);
        if ($category->beans()->exists()) {
            return back()->with('error', 'Kategori masih digunakan oleh beans. Ubah kategori beans terlebih dahulu.');
        }

        $category->delete();

        return back()->with('success', 'Kategori beans berhasil dihapus.');
    }

    public function storeMerchandise(Request $request): RedirectResponse
    {
        $data = $request->validate($this->merchandiseRules($request));
        $imagePath = $this->storeMerchandiseImage($request);
        $outletId = $data['outlet_id'];
        unset($data['image'], $data['outlet_id']);

        try {
            DB::transaction(function () use ($data, $imagePath, $outletId): void {
                $merchandise = Merchandise::create([...$data, 'image_url' => $imagePath]);
                $merchandise->outlets()->attach($outletId, [
                    'stock_unit' => $data['global_stock_unit'],
                ]);
            });
        } catch (\Throwable $exception) {
            if ($imagePath !== null) {
                Storage::disk('public')->delete($imagePath);
            }

            throw $exception;
        }

        return back()->with('success', 'Merchandise berhasil ditambahkan.');
    }

    public function updateMerchandise(Request $request, int $id): RedirectResponse
    {
        $outlets = $this->availableOutlets($request->user());
        $merchandise = $this->managedMerchandise($id, $request->user(), $outlets->modelKeys());
        $data = $request->validate($this->merchandiseRules($request, $outlets));
        $newImagePath = $this->storeMerchandiseImage($request);
        $outletId = $data['outlet_id'];
        unset($data['image'], $data['outlet_id']);
        $previousImage = $merchandise->image_url;

        try {
            DB::transaction(function () use ($merchandise, $data, $newImagePath, $outletId): void {
                if ($newImagePath !== null) {
                    $data['image_url'] = $newImagePath;
                }
                $merchandise->update($data);
                $merchandise->outlets()->syncWithoutDetaching([
                    $outletId => ['stock_unit' => $data['global_stock_unit']],
                ]);
            });
        } catch (\Throwable $exception) {
            if ($newImagePath !== null) {
                Storage::disk('public')->delete($newImagePath);
            }

            throw $exception;
        }

        if ($newImagePath !== null && $previousImage && ! Storage::disk('public')->delete($previousImage)) {
            return back()->with('error', 'Merchandise diperbarui, tetapi foto lama gagal dihapus.');
        }

        return back()->with('success', 'Merchandise berhasil diperbarui.');
    }

    public function destroyMerchandise(Request $request, int $id): RedirectResponse
    {
        $outlets = $this->availableOutlets($request->user());
        $outletIds = $outlets->modelKeys();
        $merchandise = $this->managedMerchandise($id, $request->user(), $outletIds);
        $deleteImage = false;

        DB::transaction(function () use ($merchandise, $request, $outletIds, &$deleteImage): void {
            $lockedMerchandise = Merchandise::query()->lockForUpdate()->findOrFail($merchandise->id);
            if ($request->user()->role === User::ROLE_MANAGER) {
                $deleteImage = $lockedMerchandise->image_url;
                $lockedMerchandise->delete();

                return;
            }

            $lockedMerchandise->outlets()->detach($outletIds);
            if (! $lockedMerchandise->outlets()->exists()) {
                $deleteImage = $lockedMerchandise->image_url;
                $lockedMerchandise->delete();
            }
        });

        if (is_string($deleteImage) && $deleteImage !== '' && ! Storage::disk('public')->delete($deleteImage)) {
            return back()->with('error', 'Merchandise dihapus dari outlet, tetapi fotonya gagal dihapus.');
        }

        return back()->with('success', 'Merchandise berhasil dihapus dari outlet yang dikelola.');
    }

    /**
     * @return Collection<int, Outlet>
     */
    private function availableOutlets(User $user): Collection
    {
        $outletIds = $user->role === User::ROLE_MANAGER
            ? null
            : DB::table('spv_outlet_assignments')->where('user_id', $user->id)->pluck('outlet_id');

        return Outlet::query()
            ->when($outletIds !== null, fn ($query) => $query->whereIn('id', $outletIds))
            ->orderBy('name')
            ->get();
    }

    /**
     * @param array<int, string> $outletIds
     */
    private function managedMerchandise(int $id, User $user, array $outletIds): Merchandise
    {
        return Merchandise::query()
            ->when(
                $user->role === User::ROLE_SUPERVISOR,
                fn ($query) => $query->whereHas(
                    'outlets',
                    fn ($outletQuery) => $outletQuery->whereIn('outlets.id', $outletIds),
                ),
            )
            ->findOrFail($id);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private function merchandiseRules(Request $request, ?Collection $outlets = null): array
    {
        $outlets ??= $this->availableOutlets($request->user());

        return [
            'outlet_id' => ['required', 'string', Rule::in($outlets->modelKeys())],
            'name' => ['required', 'string', 'max:255'],
            'category' => ['required', 'string', 'max:100'],
            'price' => ['required', 'numeric', 'min:0'],
            'global_stock_unit' => ['required', 'integer', 'min:0'],
            'image' => ['nullable', 'image', 'max:2048'],
        ];
    }

    private function storeMerchandiseImage(Request $request): ?string
    {
        if (! $request->hasFile('image')) {
            return null;
        }

        $path = $request->file('image')->store('uploads/merch', 'public');
        if (! is_string($path)) {
            throw new \RuntimeException('Gagal menyimpan foto merchandise.');
        }

        return $path;
    }
}
