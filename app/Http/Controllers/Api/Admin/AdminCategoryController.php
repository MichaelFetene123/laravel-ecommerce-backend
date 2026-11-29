<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AdminCategoryController extends Controller
{
    /**
     * List all categories (including inactive and subcategories) with parent and usage counts.
     */
    public function index(): JsonResponse
    {
        $categories = Category::query()
            ->with('parent:id,name,slug')
            ->withCount(['products', 'children'])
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
        $rawSlug = trim((string) $request->input('slug', ''));
        $slugSource = $rawSlug !== '' ? $rawSlug : (string) $request->input('name', '');
        $request->merge(['slug' => Str::slug($slugSource)]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'max:255', 'unique:categories,slug'],
            'parent_id' => ['nullable', 'integer', 'exists:categories,id'],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:9999'],
        ]);

        $category = Category::create([
            'name' => $validated['name'],
            'slug' => $validated['slug'],
            'parent_id' => $validated['parent_id'] ?? null,
            'description' => $validated['description'] ?? null,
            'is_active' => $validated['is_active'] ?? true,
            'sort_order' => $validated['sort_order'] ?? 0,
        ]);

        $category->load('parent:id,name,slug')->loadCount(['products', 'children']);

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

        if ($request->has('slug')) {
            $rawSlug = trim((string) $request->input('slug', ''));
            $slugSource = $rawSlug !== '' ? $rawSlug : (string) $request->input('name', $category->name);
            $request->merge(['slug' => Str::slug($slugSource)]);
        }

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'slug' => ['sometimes', 'required', 'string', 'max:255', Rule::unique('categories', 'slug')->ignore($category->id)],
            'parent_id' => ['nullable', 'integer', 'exists:categories,id'],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:9999'],
        ]);

        if (array_key_exists('parent_id', $validated) && $validated['parent_id'] !== null) {
            $parentId = (int) $validated['parent_id'];
            if ($parentId === $category->id || $this->wouldCreateCycle($category->id, $parentId)) {
                return response()->json([
                    'message' => 'A category cannot be assigned to itself or one of its subcategories.',
                ], 422);
            }
        }

        $category->update($validated);
        $category->load('parent:id,name,slug')->loadCount(['products', 'children']);

        return response()->json([
            'message' => 'Category updated successfully.',
            'category' => $category,
        ]);
    }

    /**
     * Delete a category when it has no assigned products or subcategories.
     */
    public function destroy(int $id): JsonResponse
    {
        $category = Category::findOrFail($id);

        if ($category->products()->exists()) {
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
