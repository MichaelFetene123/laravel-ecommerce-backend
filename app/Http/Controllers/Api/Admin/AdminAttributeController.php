<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Attribute;
use App\Models\AttributeValue;
use App\Services\CatalogCacheService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AdminAttributeController extends Controller
{
    public function __construct(
        protected CatalogCacheService $catalogCache
    ) {}

    /**
     * List all attributes with their option values and usage counts.
     */
    public function index(): JsonResponse
    {
        $attributes = Attribute::query()
            ->with(['values' => fn ($query) => $query->withCount('variants')->orderBy('id')])
            ->withCount('values')
            ->orderBy('name')
            ->get();

        return response()->json([
            'data' => $attributes,
        ]);
    }

    /**
     * Create a new attribute and optional initial values.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'values' => ['nullable', 'array'],
            'values.*' => ['string', 'max:120'],
        ]);

        $name = trim($validated['name']);
        if (Attribute::query()->whereRaw('LOWER(name) = ?', [strtolower($name)])->exists()) {
            throw ValidationException::withMessages([
                'name' => ['An attribute with this name already exists.'],
            ]);
        }

        $attribute = DB::transaction(function () use ($name, $validated): Attribute {
            $attribute = Attribute::create([
                'name' => $name,
                'slug' => $this->generateUniqueAttributeSlug($name),
            ]);

            foreach ($validated['values'] ?? [] as $rawValue) {
                $cleanValue = trim((string) $rawValue);
                if ($cleanValue === '') {
                    continue;
                }

                $exists = $attribute->values()
                    ->whereRaw('LOWER(value) = ?', [strtolower($cleanValue)])
                    ->exists();

                if (! $exists) {
                    $attribute->values()->create([
                        'value' => $cleanValue,
                        'slug' => $this->generateUniqueValueSlug($attribute, $cleanValue),
                    ]);
                }
            }

            return $attribute;
        });

        $this->flushCaches();
        $attribute->load(['values' => fn ($query) => $query->withCount('variants')->orderBy('id')])->loadCount('values');

        return response()->json([
            'message' => 'Attribute created successfully.',
            'data' => $attribute,
        ], 201);
    }

    /**
     * Rename an existing attribute.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $attribute = Attribute::findOrFail($id);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
        ]);

        $name = trim($validated['name']);
        $duplicate = Attribute::query()
            ->where('id', '!=', $attribute->id)
            ->whereRaw('LOWER(name) = ?', [strtolower($name)])
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages([
                'name' => ['Another attribute with this name already exists.'],
            ]);
        }

        $attribute->update([
            'name' => $name,
            'slug' => $this->generateUniqueAttributeSlug($name, $attribute->id),
        ]);

        $this->flushCaches();
        $attribute->load(['values' => fn ($query) => $query->withCount('variants')->orderBy('id')])->loadCount('values');

        return response()->json([
            'message' => 'Attribute updated successfully.',
            'data' => $attribute,
        ]);
    }

    /**
     * Delete an attribute when none of its values are assigned to product variants.
     */
    public function destroy(int $id): JsonResponse
    {
        $attribute = Attribute::findOrFail($id);

        $inUse = $attribute->values()->whereHas('variants')->exists();
        if ($inUse) {
            return response()->json([
                'message' => 'Cannot delete this attribute while its values are assigned to products.',
            ], 422);
        }

        $attribute->values()->delete();
        $attribute->delete();
        $this->flushCaches();

        return response()->json([
            'message' => 'Attribute deleted successfully.',
        ]);
    }

    /**
     * Add a new option value to an existing attribute.
     */
    public function storeValue(Request $request, int $id): JsonResponse
    {
        $attribute = Attribute::findOrFail($id);

        $validated = $request->validate([
            'value' => ['required', 'string', 'max:120'],
        ]);

        $cleanValue = trim($validated['value']);
        $exists = $attribute->values()
            ->whereRaw('LOWER(value) = ?', [strtolower($cleanValue)])
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'value' => ['This option value already exists for this attribute.'],
            ]);
        }

        $value = $attribute->values()->create([
            'value' => $cleanValue,
            'slug' => $this->generateUniqueValueSlug($attribute, $cleanValue),
        ]);

        $this->flushCaches();
        $value->loadCount('variants');

        return response()->json([
            'message' => 'Option value added successfully.',
            'data' => $value,
        ], 201);
    }

    /**
     * Update an existing option value label.
     */
    public function updateValue(Request $request, int $id, int $valueId): JsonResponse
    {
        $attribute = Attribute::findOrFail($id);
        $value = AttributeValue::query()
            ->where('attribute_id', $attribute->id)
            ->findOrFail($valueId);

        $validated = $request->validate([
            'value' => ['required', 'string', 'max:120'],
        ]);

        $cleanValue = trim($validated['value']);
        $exists = $attribute->values()
            ->where('id', '!=', $value->id)
            ->whereRaw('LOWER(value) = ?', [strtolower($cleanValue)])
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'value' => ['This option value already exists for this attribute.'],
            ]);
        }

        $value->update([
            'value' => $cleanValue,
            'slug' => $this->generateUniqueValueSlug($attribute, $cleanValue, $value->id),
        ]);

        $this->flushCaches();
        $value->loadCount('variants');

        return response()->json([
            'message' => 'Option value updated successfully.',
            'data' => $value,
        ]);
    }

    /**
     * Delete an option value and detach it from any product variants.
     */
    public function destroyValue(int $id, int $valueId): JsonResponse
    {
        $attribute = Attribute::findOrFail($id);
        $value = AttributeValue::query()
            ->where('attribute_id', $attribute->id)
            ->findOrFail($valueId);

        DB::transaction(function () use ($value): void {
            $value->variants()->detach();
            $value->delete();
        });

        $this->flushCaches();

        return response()->json([
            'message' => 'Option value deleted successfully.',
        ]);
    }

    protected function generateUniqueAttributeSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name) ?: 'attribute';
        $candidate = $base;
        $counter = 2;

        while (
            Attribute::query()
                ->where('slug', $candidate)
                ->when($ignoreId !== null, fn ($q) => $q->where('id', '!=', $ignoreId))
                ->exists()
        ) {
            $candidate = "{$base}-{$counter}";
            $counter++;
        }

        return $candidate;
    }

    protected function generateUniqueValueSlug(Attribute $attribute, string $value, ?int $ignoreValueId = null): string
    {
        $base = Str::slug($value) ?: 'option';
        $candidate = $base;
        $counter = 2;

        while (
            $attribute->values()
                ->where('slug', $candidate)
                ->when($ignoreValueId !== null, fn ($q) => $q->where('id', '!=', $ignoreValueId))
                ->exists()
        ) {
            $candidate = "{$base}-{$counter}";
            $counter++;
        }

        return $candidate;
    }

    protected function flushCaches(): void
    {
        $this->catalogCache->flushAttributes();
        $this->catalogCache->flushProducts();
    }
}
