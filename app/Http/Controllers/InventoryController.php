<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Supplier;
use App\Models\StockMovement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class InventoryController extends Controller
{
    public function __construct()
    {
        $this->middleware(['auth:sanctum', 'check.license']);
    }

    /**
     * Get inventory dashboard statistics
     */
    public function statistics(Request $request)
    {
        $user = $request->user();
        $tenantId = $user->tenant_id;

        $totalProducts = Product::where('tenant_id', $tenantId)->active()->count();
        $lowStockProducts = Product::where('tenant_id', $tenantId)->active()->lowStock()->count();
        $outOfStockProducts = Product::where('tenant_id', $tenantId)->active()->outOfStock()->count();
        $totalSuppliers = Supplier::where('tenant_id', $tenantId)->active()->count();

        $totalInventoryValue = Product::where('tenant_id', $tenantId)
            ->active()
            ->selectRaw('SUM(current_stock * cost_price) as total_value')
            ->first()
            ->total_value ?? 0;

        $recentMovements = StockMovement::where('tenant_id', $tenantId)
            ->with(['product', 'user'])
            ->orderBy('created_at', 'desc')
            ->limit(10)
            ->get();

        return response()->json([
            'total_products' => $totalProducts,
            'low_stock_products' => $lowStockProducts,
            'out_of_stock_products' => $outOfStockProducts,
            'total_suppliers' => $totalSuppliers,
            'total_inventory_value' => round($totalInventoryValue, 2),
            'recent_movements' => $recentMovements
        ]);
    }

    /**
     * Get products list
     */
    public function products(Request $request)
    {
        $user = $request->user();
        $tenantId = $user->tenant_id;

        $query = Product::where('tenant_id', $tenantId)
            ->with(['supplier']);

        // Search
        if ($request->has('search')) {
            $search = $request->get('search');
            $query->where(function($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('sku', 'like', "%{$search}%")
                  ->orWhere('category', 'like', "%{$search}%")
                  ->orWhere('brand', 'like', "%{$search}%");
            });
        }

        // Filter by category
        if ($request->has('category') && $request->get('category') !== '') {
            $query->where('category', $request->get('category'));
        }

        // Filter by stock status
        if ($request->has('stock_status')) {
            switch ($request->get('stock_status')) {
                case 'low_stock':
                    $query->lowStock();
                    break;
                case 'out_of_stock':
                    $query->outOfStock();
                    break;
                case 'normal':
                    $query->whereRaw('current_stock > minimum_stock AND current_stock < maximum_stock');
                    break;
            }
        }

        // Filter by active status
        if ($request->has('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }

        $products = $query->orderBy('name')->paginate(20);

        // Add stock status to each product
        $products->getCollection()->transform(function ($product) {
            $product->stock_status = $product->stock_status;
            return $product;
        });

        return response()->json($products);
    }

    /**
     * Store a new product
     */
    public function storeProduct(Request $request)
    {
        $user = $request->user();
        $tenantId = $user->tenant_id;

        $request->validate([
            'name' => 'required|string|max:255',
            'sku' => [
                'required',
                'string',
                'max:100',
                Rule::unique('products')->where(function ($query) use ($tenantId) {
                    return $query->where('tenant_id', $tenantId);
                })
            ],
            'description' => 'nullable|string',
            'category' => 'nullable|string|max:100',
            'brand' => 'nullable|string|max:100',
            'cost_price' => 'required|numeric|min:0',
            'selling_price' => 'required|numeric|min:0',
            'current_stock' => 'required|integer|min:0',
            'minimum_stock' => 'required|integer|min:0',
            'maximum_stock' => 'required|integer|min:0',
            'unit' => 'required|string|max:50',
            'supplier_id' => 'nullable|exists:suppliers,id',
            'expiry_date' => 'nullable|date|after:today',
            'location' => 'nullable|string|max:100',
            'notes' => 'nullable|string'
        ]);

        $product = Product::create([
            ...$request->all(),
            'tenant_id' => $tenantId
        ]);

        // Create initial stock movement if stock > 0
        if ($product->current_stock > 0) {
            StockMovement::create([
                'product_id' => $product->id,
                'type' => StockMovement::TYPE_IN,
                'quantity' => $product->current_stock,
                'reason' => 'Initial stock',
                'user_id' => $user->id,
                'tenant_id' => $tenantId
            ]);
        }

        return response()->json($product->load('supplier'), 201);
    }

    /**
     * Update a product
     */
    public function updateProduct(Request $request, Product $product)
    {
        $user = $request->user();
        $tenantId = $user->tenant_id;

        // Check tenant ownership
        if ($product->tenant_id !== $tenantId) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $request->validate([
            'name' => 'required|string|max:255',
            'sku' => [
                'required',
                'string',
                'max:100',
                Rule::unique('products')->where(function ($query) use ($tenantId) {
                    return $query->where('tenant_id', $tenantId);
                })->ignore($product->id)
            ],
            'description' => 'nullable|string',
            'category' => 'nullable|string|max:100',
            'brand' => 'nullable|string|max:100',
            'cost_price' => 'required|numeric|min:0',
            'selling_price' => 'required|numeric|min:0',
            'minimum_stock' => 'required|integer|min:0',
            'maximum_stock' => 'required|integer|min:0',
            'unit' => 'required|string|max:50',
            'supplier_id' => 'nullable|exists:suppliers,id',
            'expiry_date' => 'nullable|date|after:today',
            'location' => 'nullable|string|max:100',
            'notes' => 'nullable|string',
            'is_active' => 'boolean'
        ]);

        $product->update($request->all());

        return response()->json($product->load('supplier'));
    }

    /**
     * Delete a product
     */
    public function deleteProduct(Product $product)
    {
        $user = request()->user();
        
        // Check tenant ownership
        if ($product->tenant_id !== $user->tenant_id) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $product->delete();

        return response()->json(['message' => 'Product deleted successfully']);
    }

    /**
     * Adjust stock
     */
    public function adjustStock(Request $request, Product $product)
    {
        $user = $request->user();
        $tenantId = $user->tenant_id;

        // Check tenant ownership
        if ($product->tenant_id !== $tenantId) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $request->validate([
            'type' => 'required|in:in,out,adjustment',
            'quantity' => 'required|integer|min:1',
            'reason' => 'required|string|max:255',
            'reference' => 'nullable|string|max:100',
            'notes' => 'nullable|string'
        ]);

        DB::transaction(function () use ($request, $product, $user, $tenantId) {
            $oldStock = $product->current_stock;
            $quantity = $request->get('quantity');
            $type = $request->get('type');

            // Calculate new stock
            switch ($type) {
                case StockMovement::TYPE_IN:
                    $newStock = $oldStock + $quantity;
                    break;
                case StockMovement::TYPE_OUT:
                    $newStock = max(0, $oldStock - $quantity);
                    break;
                case StockMovement::TYPE_ADJUSTMENT:
                    $newStock = $quantity;
                    $quantity = $newStock - $oldStock;
                    break;
            }

            // Update product stock
            $product->update(['current_stock' => $newStock]);

            // Create stock movement record
            StockMovement::create([
                'product_id' => $product->id,
                'type' => $type,
                'quantity' => abs($quantity),
                'reason' => $request->get('reason'),
                'reference' => $request->get('reference'),
                'notes' => $request->get('notes'),
                'user_id' => $user->id,
                'tenant_id' => $tenantId
            ]);
        });

        return response()->json([
            'message' => 'Stock adjusted successfully',
            'product' => $product->fresh()->load('supplier')
        ]);
    }

    /**
     * Get stock movements
     */
    public function stockMovements(Request $request)
    {
        $user = $request->user();
        $tenantId = $user->tenant_id;

        $query = StockMovement::where('tenant_id', $tenantId)
            ->with(['product', 'user']);

        // Filter by product
        if ($request->has('product_id')) {
            $query->where('product_id', $request->get('product_id'));
        }

        // Filter by type
        if ($request->has('type')) {
            $query->where('type', $request->get('type'));
        }

        // Filter by date range
        if ($request->has('start_date')) {
            $query->whereDate('created_at', '>=', $request->get('start_date'));
        }

        if ($request->has('end_date')) {
            $query->whereDate('created_at', '<=', $request->get('end_date'));
        }

        $movements = $query->orderBy('created_at', 'desc')->paginate(20);

        return response()->json($movements);
    }

    /**
     * Get suppliers
     */
    public function suppliers(Request $request)
    {
        $user = $request->user();
        $tenantId = $user->tenant_id;

        $query = Supplier::where('tenant_id', $tenantId);

        // Search
        if ($request->has('search')) {
            $search = $request->get('search');
            $query->where(function($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('contact_person', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%");
            });
        }

        // Filter by active status
        if ($request->has('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }

        $suppliers = $query->withCount('products')->orderBy('name')->paginate(20);

        return response()->json($suppliers);
    }

    /**
     * Store a new supplier
     */
    public function storeSupplier(Request $request)
    {
        $user = $request->user();
        $tenantId = $user->tenant_id;

        $request->validate([
            'name' => 'required|string|max:255',
            'contact_person' => 'nullable|string|max:255',
            'email' => 'nullable|email|max:255',
            'phone' => 'nullable|string|max:20',
            'address' => 'nullable|string',
            'city' => 'nullable|string|max:100',
            'country' => 'nullable|string|max:100',
            'postal_code' => 'nullable|string|max:20',
            'website' => 'nullable|url|max:255',
            'tax_number' => 'nullable|string|max:50',
            'payment_terms' => 'nullable|string|max:100',
            'notes' => 'nullable|string'
        ]);

        $supplier = Supplier::create([
            ...$request->all(),
            'tenant_id' => $tenantId
        ]);

        return response()->json($supplier, 201);
    }

    /**
     * Update a supplier
     */
    public function updateSupplier(Request $request, Supplier $supplier)
    {
        $user = $request->user();
        
        // Check tenant ownership
        if ($supplier->tenant_id !== $user->tenant_id) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $request->validate([
            'name' => 'required|string|max:255',
            'contact_person' => 'nullable|string|max:255',
            'email' => 'nullable|email|max:255',
            'phone' => 'nullable|string|max:20',
            'address' => 'nullable|string',
            'city' => 'nullable|string|max:100',
            'country' => 'nullable|string|max:100',
            'postal_code' => 'nullable|string|max:20',
            'website' => 'nullable|url|max:255',
            'tax_number' => 'nullable|string|max:50',
            'payment_terms' => 'nullable|string|max:100',
            'notes' => 'nullable|string',
            'is_active' => 'boolean'
        ]);

        $supplier->update($request->all());

        return response()->json($supplier);
    }

    /**
     * Delete a supplier
     */
    public function deleteSupplier(Supplier $supplier)
    {
        $user = request()->user();
        
        // Check tenant ownership
        if ($supplier->tenant_id !== $user->tenant_id) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        // Check if supplier has products
        if ($supplier->products()->count() > 0) {
            return response()->json([
                'message' => 'Cannot delete supplier with associated products'
            ], 422);
        }

        $supplier->delete();

        return response()->json(['message' => 'Supplier deleted successfully']);
    }

    /**
     * Get product categories
     */
    public function categories(Request $request)
    {
        $user = $request->user();
        $tenantId = $user->tenant_id;

        $categories = Product::where('tenant_id', $tenantId)
            ->whereNotNull('category')
            ->distinct()
            ->pluck('category')
            ->filter()
            ->values();

        return response()->json($categories);
    }
}
