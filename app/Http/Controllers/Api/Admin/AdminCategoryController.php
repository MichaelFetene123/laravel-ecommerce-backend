<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Services\CatalogCacheService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class AdminCategoryController extends Controller
{
    public function __construct(
        protected CatalogCacheService $catalogCache
    ) {}

    /**
     * List all categories (including inactive and subcategories) with parent and usage counts.
     */
    public function index(): JsonResponse
    {
        $categories = Category::query()
            ->with('parent:id,name,slug')
            ->withCount(['assignedProducts as products_count', 'children'])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        return response()->json([
            'data' => $categories,
        ]);
    }

    /**
     * Create a new category.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255'],
            'parent_id' => ['nullable', 'integer', 'exists:categories,id'],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:9999'],
        ]);

        $parentId = $validated['parent_id'] ?? null;
        if ($parentId !== null) {
            $parent = Category::find($parentId);
            if ($parent && $parent->parent_id !== null) {
                return response()->json([
                    'message' => 'Subcategories can only be added under a root-level category.',
                ], 422);
            }
        }

        $rawSlug = trim((string) ($validated['slug'] ?? ''));
        $slugSource = $rawSlug !== '' ? $rawSlug : $validated['name'];

        $category = Category::create([
            'name' => trim($validated['name']),
            'slug' => $this->generateUniqueSlug($slugSource),
            'parent_id' => $validated['parent_id'] ?? null,
            'description' => $validated['description'] ?? null,
            'is_active' => $validated['is_active'] ?? true,
            'sort_order' => $validated['sort_order'] ?? 0,
        ]);

        $category->load('parent:id,name,slug')->loadCount(['assignedProducts as products_count', 'children']);

        return response()->json([
            'message' => 'Category created successfully.',
            'category' => $category,
        ], 201);
    }

    /**
     * Update an existing category.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $category = Category::findOrFail($id);

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255'],
            'parent_id' => ['nullable', 'integer', 'exists:categories,id'],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:9999'],
        ]);

        if (array_key_exists('name', $validated)) {
            $validated['name'] = trim($validated['name']);
        }

        $parentId = $validated['parent_id'] ?? null;
        if ($parentId !== null) {
            $parent = Category::find($parentId);
            if ($parent && $parent->parent_id !== null) {
                return response()->json([
                    'message' => 'Subcategories can only be added under a root-level category.',
                ], 422);
            }
        }

        $rawSlug = trim((string) ($validated['slug'] ?? ''));
        if ($rawSlug !== '') {
            $validated['slug'] = $this->generateUniqueSlug($rawSlug, $category->id);
        } elseif (array_key_exists('name', $validated)) {
            $validated['slug'] = $this->generateUniqueSlug($validated['name'], $category->id);
        } else {
            unset($validated['slug']);
        }

        if (array_key_exists('parent_id', $validated) && $validated['parent_id'] !== null) {
            $parentId = (int) $validated['parent_id'];
            if ($parentId === $category->id || $this->wouldCreateCycle($category->id, $parentId)) {
                return response()->json([
                    'message' => 'A category cannot be assigned to itself or one of its subcategories.',
                ], 422);
            }

            if ($category->children()->exists()) {
                return response()->json([
                    'message' => 'A category with subcategories must remain a root-level category.',
                ], 422);
            }

            $parent = Category::find($parentId);
            if ($parent && $parent->parent_id !== null) {
                return response()->json([
                    'message' => 'Subcategories can only be assigned under a root-level category.',
                ], 422);
            }
        }

        $category->update($validated);
        $this->catalogCache->flushCategory($category);
        $this->catalogCache->flushProducts();
        $category->load('parent:id,name,slug')->loadCount(['assignedProducts as products_count', 'children']);

        return response()->json([
            'message' => 'Category updated successfully.',
            'category' => $category,
        ]);
    }

    /**
     * Generate a unique URL slug from a category name (e.g. "Skin Care" -> "skin-care").
     */
    protected function generateUniqueSlug(string $source, ?int $ignoreId = null): string
    {
        $base = Str::slug(trim($source)) ?: 'category';
        $candidate = $base;
        $counter = 2;

        while (
            Category::query()
                ->where('slug', $candidate)
                ->when($ignoreId !== null, fn ($query) => $query->where('id', '!=', $ignoreId))
                ->exists()
        ) {
            $candidate = "{$base}-{$counter}";
            $counter++;
        }

        return $candidate;
    }

    /**
     * Delete a category when it has no assigned products or subcategories.
     */
    public function destroy(int $id): JsonResponse
    {
        $category = Category::findOrFail($id);

        if ($category->products()->exists() || $category->assignedProducts()->exists()) {
            return response()->json([
                'message' => 'Cannot delete a category with assigned products. Reassign products first.',
            ], 422);
        }

        if ($category->children()->exists()) {
            return response()->json([
                'message' => 'Cannot delete a category that has subcategories. Remove or reassign them first.',
            ], 422);
        }

        $category->delete();
        $this->catalogCache->flushCategory($category);
        $this->catalogCache->flushProducts();

        return response()->json([
            'message' => 'Category deleted successfully.',
        ]);
    }

    /**
     * Walk parent links upward from candidate parent to prevent hierarchy cycles.
     */
    protected function wouldCreateCycle(int $categoryId, int $candidateParentId): bool
    {
        $visited = [];
        $currentId = $candidateParentId;

        while ($currentId !== null && ! in_array($currentId, $visited, true)) {
            if ($currentId === $categoryId) {
                return true;
            }
            $visited[] = $currentId;
            $currentId = Category::where('id', $currentId)->value('parent_id');
        }

        return false;
    }
}
