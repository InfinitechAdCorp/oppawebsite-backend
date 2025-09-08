<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Log;

class OrderController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        try {
            $user = $request->user();
            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized access'
                ], 401);
            }

            // Check if user is admin
            $isAdmin = $user->role === 'admin' || $user->is_admin || $request->header('X-Admin-Request') === 'true';

            $query = Order::with(['orderItems']);

            // If not admin, filter by user_id
            if (!$isAdmin) {
                $query->where('user_id', $user->id);
            }

            // Apply filters for admin
            if ($isAdmin) {
                if ($request->has('status') && $request->order_status !== 'all') {
                    $query->where('status', $request->order_status);
                }

                if ($request->has('payment_method') && $request->payment_method !== 'all') {
                    $query->where('payment_method', $request->payment_method);
                }

                if ($request->has('search')) {
                    $query->where(function($q) use ($request) {
                        $q->where('order_number', 'like', '%' . $request->search . '%')
                          ->orWhere('customer_name', 'like', '%' . $request->search . '%')
                          ->orWhere('customer_email', 'like', '%' . $request->search . '%');
                    });
                }
            }

            $perPage = $request->get('per_page', 10);
            $orders = $query->orderBy('created_at', 'desc')->paginate($perPage);

            // Transform the data to match frontend expectations
            $transformedOrders = $orders->getCollection()->map(function ($order) {
                // Ensure we have numeric values with proper defaults
                $subtotal = is_numeric($order->subtotal) ? (float)$order->subtotal : 0.00;
                $deliveryFee = is_numeric($order->delivery_fee) ? (float)$order->delivery_fee : 3.99;
                $totalAmount = is_numeric($order->total_amount) ? (float)$order->total_amount : ($subtotal + $deliveryFee);

                return [
                    'id' => $order->id,
                    'order_number' => $order->order_number ?? 'ORD-' . str_pad($order->id, 6, '0', STR_PAD_LEFT),
                    'customer_name' => $order->customer_name ?? '',
                    'customer_email' => $order->customer_email ?? '',
                    'customer_phone' => $order->customer_phone ?? '',
                    'delivery_address' => $order->delivery_address ?? '',
                    'delivery_city' => $order->delivery_city ?? '',
                    'delivery_zip_code' => $order->delivery_zip_code ?? '',
                    'payment_method' => $order->payment_method ?? 'cash',
                    'status' => $order->order_status ?? $order->order_status ?? 'pending',
                    'subtotal' => $subtotal,
                    'delivery_fee' => $deliveryFee,
                    'total_amount' => $totalAmount, // Frontend expects this field name
                    'notes' => $order->notes,
                    'receipt_file' => $order->receipt_file,
                    'items' => $order->orderItems->map(function ($item) {
                        return [
                            'id' => $item->id,
                            'name' => $item->name ?? '',
                            'description' => $item->description ?? '',
                            'price' => is_numeric($item->price) ? (float)$item->price : 0.00,
                            'quantity' => is_numeric($item->quantity) ? (int)$item->quantity : 1,
                            'category' => $item->category ?? 'Korean Food',
                            'is_spicy' => (bool)($item->is_spicy ?? false),
                            'is_vegetarian' => (bool)($item->is_vegetarian ?? false),
                            'image_url' => $item->image_url ?? 'https://images.pexels.com/photos/1640777/pexels-photo-1640777.jpeg?auto=compress&cs=tinysrgb&w=100&h=100&fit=crop',
                        ];
                    })->toArray(),
                    'created_at' => $order->created_at,
                    'updated_at' => $order->updated_at,
                ];
            });

            return response()->json([
                'success' => true,
                'message' => 'Orders retrieved successfully',
                'data' => $transformedOrders->toArray(),
                'pagination' => [
                    'current_page' => $orders->currentPage(),
                    'last_page' => $orders->lastPage(),
                    'per_page' => $orders->perPage(),
                    'total' => $orders->total(),
                ]
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to retrieve orders: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve orders',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function show(Request $request, $id): JsonResponse
    {
        try {
            $user = $request->user();
            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized access'
                ], 401);
            }

            // Check if user is admin
            $isAdmin = $user->role === 'admin' || $user->is_admin || $request->header('X-Admin-Request') === 'true';

            $query = Order::with(['orderItems']);

            // If not admin, filter by user_id
            if (!$isAdmin) {
                $query->where('user_id', $user->id);
            }

            $order = $query->where('id', $id)->first();

            if (!$order) {
                return response()->json([
                    'success' => false,
                    'message' => 'Order not found'
                ], 404);
            }

            // Ensure we have numeric values with proper defaults
            $subtotal = is_numeric($order->subtotal) ? (float)$order->subtotal : 0.00;
            $deliveryFee = is_numeric($order->delivery_fee) ? (float)$order->delivery_fee : 3.99;
            $totalAmount = is_numeric($order->total_amount) ? (float)$order->total_amount : ($subtotal + $deliveryFee);

            // Transform the data
            $transformedOrder = [
                'id' => $order->id,
                'order_number' => $order->order_number ?? 'ORD-' . str_pad($order->id, 6, '0', STR_PAD_LEFT),
                'customer_name' => $order->customer_name ?? '',
                'customer_email' => $order->customer_email ?? '',
                'customer_phone' => $order->customer_phone ?? '',
                'delivery_address' => $order->delivery_address ?? '',
                'delivery_city' => $order->delivery_city ?? '',
                'delivery_zip_code' => $order->delivery_zip_code ?? '',
                'payment_method' => $order->payment_method ?? 'cash',
                'status' => $order->order_status ?? $order->order_status ?? 'pending',
                'subtotal' => $subtotal,
                'delivery_fee' => $deliveryFee,
                'total_amount' => $totalAmount, // Frontend expects this field name
                'notes' => $order->notes,
                'receipt_file' => $order->receipt_file,
                'items' => $order->orderItems->map(function ($item) {
                    return [
                        'id' => $item->id,
                        'name' => $item->name ?? '',
                        'description' => $item->description ?? '',
                        'price' => is_numeric($item->price) ? (float)$item->price : 0.00,
                        'quantity' => is_numeric($item->quantity) ? (int)$item->quantity : 1,
                        'category' => $item->category ?? 'Korean Food',
                        'is_spicy' => (bool)($item->is_spicy ?? false),
                        'is_vegetarian' => (bool)($item->is_vegetarian ?? false),
                        'image_url' => $item->image_url ?? 'https://images.pexels.com/photos/1640777/pexels-photo-1640777.jpeg?auto=compress&cs=tinysrgb&w=100&h=100&fit=crop',
                    ];
                })->toArray(),
                'created_at' => $order->created_at,
                'updated_at' => $order->updated_at,
            ];

            return response()->json([
                'success' => true,
                'message' => 'Order retrieved successfully',
                'data' => $transformedOrder
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to retrieve order: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve order',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function update(Request $request, $id): JsonResponse
    {
        try {
            $user = $request->user();
            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized access'
                ], 401);
            }

            // Check if user is admin
            $isAdmin = $user->role === 'admin' || $user->is_admin || $request->header('X-Admin-Request') === 'true';

            if (!$isAdmin) {
                return response()->json([
                    'success' => false,
                    'message' => 'Admin access required'
                ], 403);
            }

            $validator = Validator::make($request->all(), [
                'order_status' => 'required|in:pending,confirmed,preparing,ready,delivered,cancelled',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $order = Order::find($id);

            if (!$order) {
                return response()->json([
                    'success' => false,
                    'message' => 'Order not found'
                ], 404);
            }

            // Update status
            $order->order_status = $request->order_status;
            $order->save();

            return response()->json([
                'success' => true,
                'message' => 'Order status updated successfully',
                'data' => [
                    'order' => [
                        'id' => $order->id,
                        'status' => $order->order_status,
                        'updated_at' => $order->updated_at,
                    ]
                ]
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to update order: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to update order',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function store(Request $request): JsonResponse
    {
        try {
            $user = $request->user();
            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized access'
                ], 401);
            }

            $validator = Validator::make($request->all(), [
                'items' => 'required|array|min:1',
                'items.*.name' => 'required|string|max:255',
                'items.*.price' => 'required|numeric|min:0',
                'items.*.quantity' => 'required|integer|min:1',
                'items.*.category' => 'nullable|string|max:100',
                'items.*.description' => 'nullable|string',
                'items.*.is_spicy' => 'boolean',
                'items.*.is_vegetarian' => 'boolean',
                'items.*.image_url' => 'nullable|string',
                'payment_method' => 'required|in:cash,gcash,paypal,bpi,maya',
                'delivery_address' => 'required|string|max:500',
                'delivery_city' => 'required|string|max:100',
                'delivery_zip_code' => 'required|string|max:20',
                'customer_name' => 'required|string|max:255',
                'customer_email' => 'required|email|max:255',
                'customer_phone' => 'required|string|max:20',
                'receipt_file' => 'nullable|string',
                'notes' => 'nullable|string|max:1000',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            DB::beginTransaction();

            $subtotal = 0;
            foreach ($request->items as $item) {
                $subtotal += (float)$item['price'] * (int)$item['quantity'];
            }

            $deliveryFee = 3.99;
            $totalAmount = $subtotal + $deliveryFee;

            $orderNumber = 'ORD-' . time() . rand(100, 999);

            $order = Order::create([
                'user_id' => $user->id,
                'order_number' => $orderNumber,
                'total_amount' => $totalAmount,
                'subtotal' => $subtotal,
                'delivery_fee' => $deliveryFee,
                'payment_method' => $request->payment_method,
                'delivery_address' => $request->delivery_address,
                'delivery_city' => $request->delivery_city,
                'delivery_zip_code' => $request->delivery_zip_code,
                'customer_name' => $request->customer_name,
                'customer_email' => $request->customer_email,
                'customer_phone' => $request->customer_phone,
                'receipt_file' => $request->receipt_file,
                'notes' => $request->notes,
                'order_status' => 'pending',
            ]);

            // Handle items
            foreach ($request->items as $item) {
                OrderItem::create([
                    'order_id' => $order->id,
                    'name' => $item['name'],
                    'description' => $item['description'] ?? null,
                    'price' => (float)$item['price'],
                    'quantity' => (int)$item['quantity'],
                    'category' => $item['category'] ?? 'Korean Food',
                    'is_spicy' => (bool)($item['is_spicy'] ?? false),
                    'is_vegetarian' => (bool)($item['is_vegetarian'] ?? false),
                    'image_url' => $item['image_url'] ?? null,
                    'subtotal' => (float)$item['price'] * (int)$item['quantity'],
                ]);
            }

            DB::commit();

            $order->load('orderItems');

            // Transform response
            $transformedOrder = [
                'id' => $order->id,
                'order_number' => $order->order_number,
                'customer_name' => $order->customer_name,
                'customer_email' => $order->customer_email,
                'customer_phone' => $order->customer_phone,
                'delivery_address' => $order->delivery_address,
                'delivery_city' => $order->delivery_city,
                'delivery_zip_code' => $order->delivery_zip_code,
                'payment_method' => $order->payment_method,
                'status' => $order->order_status,
                'subtotal' => (float)$order->subtotal,
                'delivery_fee' => (float)$order->delivery_fee,
                'total_amount' => (float)$order->total_amount, // Frontend expects this field name
                'notes' => $order->notes,
                'receipt_file' => $order->receipt_file,
                'items' => $order->orderItems->toArray(),
                'created_at' => $order->created_at,
                'updated_at' => $order->updated_at,
            ];

            return response()->json([
                'success' => true,
                'message' => 'Order created successfully',
                'data' => [
                    'order' => $transformedOrder
                ]
            ], 201);

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to create order: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to create order',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function getOrderItems(Request $request): JsonResponse
    {
        try {
            $user = $request->user();
            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized access'
                ], 401);
            }

            $orderItems = OrderItem::whereHas('order', function ($query) use ($user) {
                $query->where('user_id', $user->id);
            })
            ->with(['order:id,order_number,created_at,order_status'])
            ->orderBy('created_at', 'desc')
            ->paginate(20);

            return response()->json([
                'success' => true,
                'message' => 'Order items retrieved successfully',
                'data' => [
                    'items' => $orderItems->items(),
                    'pagination' => [
                        'current_page' => $orderItems->currentPage(),
                        'last_page' => $orderItems->lastPage(),
                        'per_page' => $orderItems->perPage(),
                        'total' => $orderItems->total(),
                    ]
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve order items',
                'error' => $e->getMessage()
            ], 500);
        }
    }
}