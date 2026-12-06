<?php

use App\Jobs\ProcessPaidOrder;
use App\Models\Address;
use App\Models\Attribute;
use App\Models\Category;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\postJson;
use function Pest\Laravel\withHeaders;

uses(RefreshDatabase::class);

beforeEach(function () {
    Config::set('services.chapa.secret_key', 'CHASECK_TEST-1234567890');
    Config::set('services.chapa.base_url', 'https://api.chapa.co/v1');
    Config::set('services.chapa.webhook_secret', 'CHASECK_TEST-1234567890');
});

test('unauthenticated checkout request is rejected', function () {
    postJson('/api/checkout', [
        'items' => [['product_variant_id' => 1, 'quantity' => 1]],
        'return_url' => 'http://localhost:3000/orders/success',
    ])->assertUnauthorized();
});

test('authenticated user can checkout and initialize chapa payment', function () {
    /** @var User $user */
    $user = User::factory()->create([
        'name' => 'Abebe Bikila',
        'email' => 'abebe@example.com',
    ]);

    $category = Category::factory()->create(['name' => 'Shoes']);
    $product = Product::factory()->create([
        'category_id' => $category->id,
        'title' => 'Running Sneakers',
    ]);

    $variant = ProductVariant::factory()->create([
        'product_id' => $product->id,
        'sku' => 'RUN-SNK-42',
        'price' => 2500.00,
        'stock_quantity' => 10,
    ]);

    Http::fake([
        'https://api.chapa.co/v1/transaction/initialize' => Http::response([
            'status' => 'success',
            'message' => 'Hosted Link',
            'data' => [
                'checkout_url' => 'https://checkout.chapa.co/checkout/payment/CHAPA-12345',
            ],
        ], 200),
    ]);

    actingAs($user, 'sanctum');

    $response = postJson('/api/checkout', [
        'items' => [
            [
                'product_variant_id' => $variant->id,
                'quantity' => 2,
            ],
        ],
        'return_url' => 'http://localhost:3000/orders/success',
    ]);

    $response->assertCreated()
        ->assertJson([
            'message' => 'Checkout initialized successfully.',
            'checkout_url' => 'https://checkout.chapa.co/checkout/payment/CHAPA-12345',
        ])
        ->assertJsonStructure([
            'order' => [
                'id',
                'order_number',
                'tx_ref',
                'subtotal',
                'total',
                'items',
            ],
            'tx_ref',
            'checkout_url',
        ]);

    $txRef = $response->json('tx_ref');

    // Verify database records
    assertDatabaseHas('orders', [
        'user_id' => $user->id,
        'tx_ref' => $txRef,
        'status' => 'pending',
        'subtotal' => 5000.00,
        'total' => 5000.00,
        'currency' => 'ETB',
    ]);

    assertDatabaseHas('order_items', [
        'product_variant_id' => $variant->id,
        'product_title_snapshot' => 'Running Sneakers',
        'variant_sku_snapshot' => 'RUN-SNK-42',
        'unit_price_snapshot' => 2500.00,
        'quantity' => 2,
        'line_total' => 5000.00,
    ]);

    assertDatabaseHas('payments', [
        'tx_ref' => $txRef,
        'amount' => 5000.00,
        'currency' => 'ETB',
        'status' => 'initiated',
    ]);

    Http::assertSent(function ($request) {
        $description = $request['customization']['description'] ?? '';

        return ! str_contains($description, '#') && preg_match('/^[a-zA-Z0-9\-_ .]+$/', $description);
    });
});

test('checkout fails when requested variant quantity exceeds available stock', function () {
    /** @var User $user */
    $user = User::factory()->create();

    $product = Product::factory()->create(['title' => 'Limited Edition Watch']);
    $variant = ProductVariant::factory()->create([
        'product_id' => $product->id,
        'sku' => 'WATCH-LTD',
        'price' => 15000.00,
        'stock_quantity' => 1,
    ]);

    actingAs($user, 'sanctum');

    $response = postJson('/api/checkout', [
        'items' => [
            [
                'product_variant_id' => $variant->id,
                'quantity' => 5, // Exceeds stock of 1
            ],
        ],
        'return_url' => 'http://localhost:3000/orders/success',
    ]);

    $response->assertUnprocessable()
        ->assertJsonValidationErrors(['items']);
});

test('checkout rolls back transaction if Chapa initialization fails', function () {
    /** @var User $user */
    $user = User::factory()->create();

    $product = Product::factory()->create();
    $variant = ProductVariant::factory()->create([
        'product_id' => $product->id,
        'price' => 100.00,
        'stock_quantity' => 10,
    ]);

    Http::fake([
        'https://api.chapa.co/v1/transaction/initialize' => Http::response([
            'message' => 'Invalid key or unauthorized',
            'status' => 'failed',
        ], 401),
    ]);

    actingAs($user, 'sanctum');

    $response = postJson('/api/checkout', [
        'items' => [
            [
                'product_variant_id' => $variant->id,
                'quantity' => 1,
            ],
        ],
        'return_url' => 'http://localhost:3000/orders/success',
    ]);

    $response->assertStatus(422)
        ->assertJsonFragment([
            'message' => 'Payment initialization failed: Chapa initialization failed: {"message":"Invalid key or unauthorized","status":"failed"}',
        ]);

    expect(Order::count())->toBe(0);
    expect(OrderItem::count())->toBe(0);
    expect(Payment::count())->toBe(0);
});

test('webhook verifies signature, marks payment success, order paid, and dispatches stock job', function () {
    Queue::fake();

    /** @var User $user */
    $user = User::factory()->create();
    $order = Order::factory()->create([
        'user_id' => $user->id,
        'tx_ref' => 'TX-TEST-WEBHOOK-99',
        'status' => 'pending',
        'total' => 1200.00,
    ]);

    $payment = Payment::factory()->create([
        'order_id' => $order->id,
        'tx_ref' => 'TX-TEST-WEBHOOK-99',
        'amount' => 1200.00,
        'status' => 'initiated',
    ]);

    $payload = [
        'event' => 'charge.complete',
        'tx_ref' => 'TX-TEST-WEBHOOK-99',
        'reference' => 'CHAPA-REF-998877',
        'status' => 'success',
        'amount' => 1200.00,
        'currency' => 'ETB',
        'payment_method' => 'telebirr',
    ];

    $rawContent = json_encode($payload);
    $signature = hash_hmac('sha256', (string) $rawContent, 'CHASECK_TEST-1234567890');

    $response = withHeaders([
        'x-chapa-signature' => $signature,
    ])->postJson('/api/webhooks/chapa', $payload);

    $response->assertSuccessful()
        ->assertJson(['status' => 'success']);

    $payment->refresh();
    $order->refresh();

    expect($payment->status)->toBe('success')
        ->and($payment->chapa_reference)->toBe('CHAPA-REF-998877')
        ->and($payment->channel)->toBe('telebirr')
        ->and($payment->verified_at)->not->toBeNull()
        ->and($order->status)->toBe('paid')
        ->and($order->paid_at)->not->toBeNull();

    Queue::assertPushed(ProcessPaidOrder::class, function ($job) use ($order) {
        return $job->orderId === $order->id;
    });
});

test('webhook rejects invalid x-chapa-signature with 401', function () {
    $payload = [
        'tx_ref' => 'TX-INVALID-SIG',
        'status' => 'success',
    ];

    $response = withHeaders([
        'x-chapa-signature' => 'invalid-tampered-signature',
    ])->postJson('/api/webhooks/chapa', $payload);

    $response->assertStatus(401)
        ->assertJson(['message' => 'Invalid webhook signature.']);
});

test('webhook handles duplicate idempotent notifications without re-dispatching', function () {
    Queue::fake();

    /** @var User $user */
    $user = User::factory()->create();
    $order = Order::factory()->create([
        'user_id' => $user->id,
        'tx_ref' => 'TX-IDEMPOTENT-100',
        'status' => 'paid',
        'paid_at' => now(),
    ]);

    Payment::factory()->create([
        'order_id' => $order->id,
        'tx_ref' => 'TX-IDEMPOTENT-100',
        'status' => 'success',
        'verified_at' => now(),
    ]);

    $payload = [
        'tx_ref' => 'TX-IDEMPOTENT-100',
        'status' => 'success',
    ];

    $signature = hash_hmac('sha256', (string) json_encode($payload), 'CHASECK_TEST-1234567890');

    $response = withHeaders([
        'x-chapa-signature' => $signature,
    ])->postJson('/api/webhooks/chapa', $payload);

    $response->assertSuccessful()
        ->assertJson([
            'status' => 'success',
            'message' => 'Payment has already been successfully processed.',
        ]);

    Queue::assertNothingPushed();
});

test('ProcessPaidOrder job decrements variant stock correctly', function () {
    $product = Product::factory()->create();
    $variant = ProductVariant::factory()->create([
        'product_id' => $product->id,
        'stock_quantity' => 15,
    ]);

    $user = User::factory()->create();
    $order = Order::factory()->create([
        'user_id' => $user->id,
        'status' => 'paid',
    ]);

    OrderItem::factory()->create([
        'order_id' => $order->id,
        'product_variant_id' => $variant->id,
        'quantity' => 4,
    ]);

    // Execute the job synchronously
    $job = new ProcessPaidOrder($order->id);
    $job->handle();

    $variant->refresh();
    expect($variant->stock_quantity)->toBe(11);
});

test('server-to-server verification synchronizes paid order and dispatches ProcessPaidOrder', function () {
    Queue::fake();

    /** @var User $user */
    $user = User::factory()->create();
    $order = Order::factory()->create([
        'user_id' => $user->id,
        'order_number' => 'ORD-SYNC-101',
        'tx_ref' => 'TX-SYNC-101',
        'status' => 'pending',
        'total' => 3000.00,
    ]);

    Payment::factory()->create([
        'order_id' => $order->id,
        'tx_ref' => 'TX-SYNC-101',
        'amount' => 3000.00,
        'status' => 'initiated',
    ]);

    Http::fake([
        'https://api.chapa.co/v1/transaction/verify/TX-SYNC-101' => Http::response([
            'message' => 'Payment details',
            'status' => 'success',
            'data' => [
                'status' => 'success',
                'reference' => 'CHAPA-REF-101',
                'method' => 'telebirr',
                'amount' => 3000.00,
            ],
        ], 200),
    ]);

    actingAs($user, 'sanctum');

    $response = postJson('/api/checkout/verify', [
        'tx_ref' => 'TX-SYNC-101',
    ]);

    $response->assertOk()
        ->assertJson([
            'status' => 'success',
            'message' => 'Payment verified successfully.',
        ]);

    $order->refresh();
    expect($order->status)->toBe('paid')
        ->and($order->paid_at)->not->toBeNull();

    Queue::assertPushed(ProcessPaidOrder::class, function ($job) use ($order) {
        return $job->orderId === $order->id;
    });
});

test('server-to-server verification handles failed payment status correctly', function () {
    Queue::fake();

    /** @var User $user */
    $user = User::factory()->create();
    $order = Order::factory()->create([
        'user_id' => $user->id,
        'tx_ref' => 'TX-FAIL-102',
        'status' => 'pending',
        'total' => 1500.00,
    ]);

    Payment::factory()->create([
        'order_id' => $order->id,
        'tx_ref' => 'TX-FAIL-102',
        'amount' => 1500.00,
        'status' => 'initiated',
    ]);

    Http::fake([
        'https://api.chapa.co/v1/transaction/verify/TX-FAIL-102' => Http::response([
            'message' => 'Payment details',
            'status' => 'success',
            'data' => [
                'status' => 'failed',
                'reference' => 'CHAPA-FAIL-102',
            ],
        ], 200),
    ]);

    actingAs($user, 'sanctum');

    $response = postJson('/api/checkout/verify', [
        'tx_ref' => 'TX-FAIL-102',
    ]);

    $response->assertOk()
        ->assertJson([
            'status' => 'failed',
            'message' => 'Payment verification failed.',
        ]);

    $order->refresh();
    expect($order->status)->toBe('failed');
    Queue::assertNothingPushed();
});

test('customer can initiate payment for an existing pending order', function () {
    /** @var User $user */
    $user = User::factory()->create([
        'name' => 'Sara Tesfaye',
        'email' => 'sara@example.com',
    ]);

    $product = Product::factory()->create(['title' => 'Ethiopian Coffee Beans']);
    $variant = ProductVariant::factory()->create([
        'product_id' => $product->id,
        'price' => 850.00,
        'stock_quantity' => 20,
    ]);

    $order = Order::factory()->create([
        'user_id' => $user->id,
        'order_number' => 'ORD-EXISTING-200',
        'status' => 'pending',
        'total' => 1700.00,
    ]);

    OrderItem::factory()->create([
        'order_id' => $order->id,
        'product_variant_id' => $variant->id,
        'quantity' => 2,
        'unit_price_snapshot' => 850.00,
        'line_total' => 1700.00,
    ]);

    Http::fake([
        'https://api.chapa.co/v1/transaction/initialize' => Http::response([
            'status' => 'success',
            'message' => 'Hosted Link',
            'data' => [
                'checkout_url' => 'https://checkout.chapa.co/checkout/payment/CHAPA-EXISTING-200',
            ],
        ], 200),
    ]);

    actingAs($user, 'sanctum');

    $response = postJson('/api/orders/ORD-EXISTING-200/pay', [
        'return_url' => 'http://localhost:3000/checkout/callback',
    ]);

    $response->assertOk()
        ->assertJson([
            'message' => 'Payment initialized successfully.',
            'checkout_url' => 'https://checkout.chapa.co/checkout/payment/CHAPA-EXISTING-200',
        ]);

    $order->refresh();
    expect($order->status)->toBe('pending');
    assertDatabaseHas('payments', [
        'order_id' => $order->id,
        'status' => 'initiated',
        'amount' => 1700.00,
    ]);
});

test('initiating payment for already paid order fails with 422', function () {
    /** @var User $user */
    $user = User::factory()->create();
    $order = Order::factory()->create([
        'user_id' => $user->id,
        'order_number' => 'ORD-ALREADY-PAID',
        'status' => 'paid',
        'total' => 500.00,
    ]);

    actingAs($user, 'sanctum');

    $response = postJson('/api/orders/ORD-ALREADY-PAID/pay');
    $response->assertStatus(422)
        ->assertJson([
            'message' => 'This order has already been paid.',
        ]);
});

test('customer can verify payment by order_number', function () {
    Queue::fake();

    /** @var User $user */
    $user = User::factory()->create();
    $order = Order::factory()->create([
        'user_id' => $user->id,
        'order_number' => 'ORD-SYNC-ORDER-NUM',
        'tx_ref' => 'TX-SYNC-ORDER-NUM',
        'status' => 'pending',
        'total' => 1000.00,
    ]);

    Payment::factory()->create([
        'order_id' => $order->id,
        'tx_ref' => 'TX-SYNC-ORDER-NUM',
        'status' => 'initiated',
        'amount' => 1000.00,
    ]);

    Http::fake([
        'https://api.chapa.co/v1/transaction/verify/TX-SYNC-ORDER-NUM' => Http::response([
            'message' => 'Payment details',
            'status' => 'success',
            'data' => [
                'status' => 'success',
                'reference' => 'CHAPA-REF-ORDER-NUM',
                'method' => 'card',
            ],
        ], 200),
    ]);

    actingAs($user, 'sanctum');

    $response = postJson('/api/orders/ORD-SYNC-ORDER-NUM/verify');

    $response->assertOk()
        ->assertJson([
            'status' => 'success',
            'message' => 'Payment verified successfully.',
        ]);

    $order->refresh();
    expect($order->status)->toBe('paid');
});

test('checkout embeds tx_ref and order_number in return_url sent to Chapa', function () {
    /** @var User $user */
    $user = User::factory()->create();
    $product = Product::factory()->create();
    $variant = ProductVariant::factory()->create([
        'product_id' => $product->id,
        'price' => 500.00,
        'stock_quantity' => 10,
    ]);

    Http::fake([
        'https://api.chapa.co/v1/transaction/initialize' => Http::response([
            'status' => 'success',
            'data' => [
                'checkout_url' => 'https://checkout.chapa.co/checkout/payment/CHAPA-URL-PARAMS',
            ],
        ], 200),
    ]);

    actingAs($user, 'sanctum');

    $response = postJson('/api/checkout', [
        'items' => [
            ['product_variant_id' => $variant->id, 'quantity' => 1],
        ],
        'return_url' => 'http://localhost:3000/checkout/callback',
    ]);

    $response->assertCreated();
    $txRef = $response->json('tx_ref');
    $orderNumber = $response->json('order.order_number');

    Http::assertSent(function ($request) use ($txRef, $orderNumber) {
        $returnUrl = $request['return_url'] ?? '';

        return str_contains($returnUrl, "tx_ref={$txRef}") && str_contains($returnUrl, "order_number={$orderNumber}");
    });
});

test('verification succeeds when order_number is provided instead of tx_ref', function () {
    Queue::fake();

    /** @var User $user */
    $user = User::factory()->create();
    $order = Order::factory()->create([
        'user_id' => $user->id,
        'order_number' => 'ORD-PARAM-LOOKUP',
        'tx_ref' => 'TX-PARAM-LOOKUP',
        'status' => 'pending',
        'total' => 2000.00,
    ]);

    Payment::factory()->create([
        'order_id' => $order->id,
        'tx_ref' => 'TX-PARAM-LOOKUP',
        'status' => 'initiated',
        'amount' => 2000.00,
    ]);

    Http::fake([
        'https://api.chapa.co/v1/transaction/verify/TX-PARAM-LOOKUP' => Http::response([
            'message' => 'Payment details',
            'status' => 'success',
            'data' => [
                'status' => 'success',
                'reference' => 'CHAPA-PARAM-LOOKUP',
            ],
        ], 200),
    ]);

    actingAs($user, 'sanctum');

    $response = postJson('/api/checkout/verify', [
        'order_number' => 'ORD-PARAM-LOOKUP',
    ]);

    $response->assertOk()
        ->assertJson([
            'status' => 'success',
            'message' => 'Payment verified successfully.',
        ]);

    $order->refresh();
    expect($order->status)->toBe('paid');
});

test('verification succeeds with fallback to latest pending order when no params provided', function () {
    Queue::fake();

    /** @var User $user */
    $user = User::factory()->create();
    $order = Order::factory()->create([
        'user_id' => $user->id,
        'order_number' => 'ORD-FALLBACK-LATEST',
        'tx_ref' => 'TX-FALLBACK-LATEST',
        'status' => 'pending',
        'total' => 1500.00,
    ]);

    Payment::factory()->create([
        'order_id' => $order->id,
        'tx_ref' => 'TX-FALLBACK-LATEST',
        'status' => 'initiated',
        'amount' => 1500.00,
    ]);

    Http::fake([
        'https://api.chapa.co/v1/transaction/verify/TX-FALLBACK-LATEST' => Http::response([
            'message' => 'Payment details',
            'status' => 'success',
            'data' => [
                'status' => 'success',
                'reference' => 'CHAPA-FALLBACK-REF',
            ],
        ], 200),
    ]);

    actingAs($user, 'sanctum');

    // Neither tx_ref nor order_number provided
    $response = postJson('/api/checkout/verify', []);

    $response->assertOk()
        ->assertJson([
            'status' => 'success',
            'message' => 'Payment verified successfully.',
        ]);

    $order->refresh();
    expect($order->status)->toBe('paid');
});

test('verification returns 404 when no reference and no pending order exists', function () {
    /** @var User $user */
    $user = User::factory()->create();

    actingAs($user, 'sanctum');

    // No pending orders for user, and no reference provided
    $response = postJson('/api/checkout/verify', []);

    $response->assertStatus(404)
        ->assertJson([
            'message' => 'No transaction reference or associated order found to verify.',
        ]);
});

test('checkout succeeds with valid user billing_address_id and associates it with order', function () {
    /** @var User $user */
    $user = User::factory()->create();
    $address = Address::factory()->create(['user_id' => $user->id]);

    $category = Category::factory()->create();
    $product = Product::factory()->create(['category_id' => $category->id]);
    $variant = ProductVariant::factory()->create([
        'product_id' => $product->id,
        'price' => 500.00,
        'stock_quantity' => 10,
    ]);

    Http::fake([
        'https://api.chapa.co/v1/transaction/initialize' => Http::response([
            'status' => 'success',
            'message' => 'Hosted Link',
            'data' => [
                'checkout_url' => 'https://checkout.chapa.co/checkout/payment/CHAPA-ADDR-1',
            ],
        ], 200),
    ]);

    actingAs($user, 'sanctum');

    $response = postJson('/api/checkout', [
        'items' => [
            ['product_variant_id' => $variant->id, 'quantity' => 1],
        ],
        'billing_address_id' => $address->id,
        'return_url' => 'http://localhost:3000/orders/success',
    ]);

    $response->assertCreated();
    assertDatabaseHas('orders', [
        'user_id' => $user->id,
        'billing_address_id' => $address->id,
        'total' => 500.00,
    ]);
});

test('checkout fails with 422 if billing_address_id belongs to another user', function () {
    /** @var User $user1 */
    $user1 = User::factory()->create();
    /** @var User $user2 */
    $user2 = User::factory()->create();
    $otherUserAddress = Address::factory()->create(['user_id' => $user2->id]);

    $category = Category::factory()->create();
    $product = Product::factory()->create(['category_id' => $category->id]);
    $variant = ProductVariant::factory()->create([
        'product_id' => $product->id,
        'price' => 500.00,
        'stock_quantity' => 10,
    ]);

    actingAs($user1, 'sanctum');

    $response = postJson('/api/checkout', [
        'items' => [
            ['product_variant_id' => $variant->id, 'quantity' => 1],
        ],
        'billing_address_id' => $otherUserAddress->id,
        'return_url' => 'http://localhost:3000/orders/success',
    ]);

    $response->assertUnprocessable()
        ->assertJsonValidationErrors(['billing_address_id']);
});

test('checkout maps dummy example.com email to valid domain for Chapa initialization', function () {
    /** @var User $user */
    $user = User::factory()->create([
        'email' => 'seeded.user@example.com',
    ]);

    $category = Category::factory()->create();
    $product = Product::factory()->create(['category_id' => $category->id]);
    $variant = ProductVariant::factory()->create([
        'product_id' => $product->id,
        'price' => 1000.00,
        'stock_quantity' => 5,
    ]);

    Http::fake([
        'https://api.chapa.co/v1/transaction/initialize' => Http::response([
            'status' => 'success',
            'message' => 'Hosted Link',
            'data' => [
                'checkout_url' => 'https://checkout.chapa.co/checkout/payment/CHAPA-EMAIL-TEST',
            ],
        ], 200),
    ]);

    actingAs($user, 'sanctum');

    $response = postJson('/api/checkout', [
        'items' => [
            ['product_variant_id' => $variant->id, 'quantity' => 1],
        ],
        'return_url' => 'http://localhost:3000/orders/success',
    ]);

    $response->assertCreated();

    Http::assertSent(function ($request) {
        return $request->url() === 'https://api.chapa.co/v1/transaction/initialize'
            && $request['email'] === 'seeded.user@gmail.com';
    });
});

test('checkout stores only the customer selected attribute value when variant has multiple options', function () {
    $user = User::factory()->create();
    $category = Category::factory()->create(['name' => 'Body Care']);
    $product = Product::factory()->create([
        'category_id' => $category->id,
        'title' => 'Body Cream Scrubs',
    ]);
    $variant = ProductVariant::factory()->create([
        'product_id' => $product->id,
        'price' => 1200,
        'stock_quantity' => 10,
    ]);

    $colorAttr = Attribute::create(['name' => 'Color', 'slug' => 'color']);
    $silver = $colorAttr->values()->create(['value' => 'Silver', 'slug' => 'silver']);
    $navy = $colorAttr->values()->create(['value' => 'Navy Blue', 'slug' => 'navy-blue']);
    $silverBlack = $colorAttr->values()->create(['value' => 'Silver / Black', 'slug' => 'silver-black']);
    $variant->attributeValues()->sync([$silver->id, $navy->id, $silverBlack->id]);

    Http::fake([
        'https://api.chapa.co/v1/transaction/initialize' => Http::response([
            'status' => 'success',
            'data' => [
                'checkout_url' => 'https://checkout.chapa.co/checkout/payment/CHAPA-ATTR-TEST',
            ],
        ], 200),
    ]);

    actingAs($user, 'sanctum');

    $response = postJson('/api/checkout', [
        'items' => [
            [
                'product_variant_id' => $variant->id,
                'quantity' => 1,
                'selected_attributes' => [
                    ['attribute' => 'Color', 'value' => 'Navy Blue'],
                ],
            ],
        ],
        'return_url' => 'http://localhost:3000/orders/success',
    ])->assertCreated();

    $orderItem = OrderItem::where('order_id', $response->json('order.id'))->firstOrFail();

    expect($orderItem->variant_attributes_snapshot)->toBe([
        ['attribute' => 'Color', 'value' => 'Navy Blue'],
    ]);
});
