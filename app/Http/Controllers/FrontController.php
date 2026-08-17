<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\FoodItem;
use App\Models\FoodCategory;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\Review; // Review model import kora holo
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;

class FrontController extends Controller
{
    // table_id ডিকোড করার জন্য একটি প্রাইভেট মেথড
    private function decodeTableId($id) {
        return base64_decode($id);
    }

    public function index($table_id)
    {
        $decoded_id = $this->decodeTableId($table_id);

        $featuredFoods = FoodItem::where('is_available', 1)
                                 ->where('is_featured', 1)
                                 ->orderBy('id', 'desc')
                                 ->paginate(12);

        return view('index', [
            'table_id' => $table_id,
            'decoded_table_id' => $decoded_id,
            'featuredFoods' => $featuredFoods
        ]);
    }

    public function menu(Request $request, $table_id)
    {
        $decoded_id = $this->decodeTableId($table_id);

        $categories = FoodCategory::with(['foodItems' => function($query) {
            $query->where('is_available', 1);
        }])->whereNull('parent_category_id')
          ->where('status', 1)
          ->paginate(3); // ক্যাটাগরি পেজিনেশন

        return view('menu', [
            'table_id' => $table_id,
            'decoded_table_id' => $decoded_id,
            'categories' => $categories
        ]);
    }

    public function categoryWiseProducts(Request $request, $category_id, $table_id)
    {
        $decoded_id = $this->decodeTableId($table_id);

        $category = FoodCategory::where('id', $category_id)->where('status', 1)->firstOrFail();

        $foodItems = $category->foodItems()->where('is_available', 1)->paginate(12);

        return view('category-wise-products', compact('category', 'foodItems', 'table_id', 'decoded_id'));
    }

    private function getCartKey($decoded_id)
    {
        return 'web_cart_table_' . $decoded_id;
    }

    public function cart($table_id)
{
    $decoded_id = $this->decodeTableId($table_id);
    $cartKey = $this->getCartKey($decoded_id);
    $cart = Session::get($cartKey, []);

    $subtotal = 0;
    foreach ($cart as $item) {
        $subtotal += $item['price'] * $item['qty'];
    }

    $taxSetting = DB::table('tax_settings')->first();
    $vat_rate = $taxSetting->vat_rate ?? 0;

    // সার্ভিস চার্জ শুধু Dine-In এর জন্য (QR অর্ডার সাধারণত Dine-In হয়)
    $service_charge_rate = $taxSetting->service_charge ?? 0;

    // নতুন লজিক: সার্ভিস চার্জ ও ভ্যাট ক্যালকুলেশন (রাউন্ড ফিগার)
    $service_amount = round(($subtotal * $service_charge_rate) / 100);
    $vat_amount = round((($subtotal + $service_amount) * $vat_rate) / 100);
    $grand_total = round($subtotal + $vat_amount + $service_amount);

    return view('cart', compact('table_id', 'decoded_id', 'cart', 'subtotal', 'vat_rate', 'vat_amount', 'service_charge_rate', 'service_amount', 'grand_total'));
}

    public function checkout(Request $request)
{
    $decoded_id = $this->decodeTableId($request->table_id);
    $cartKey = $this->getCartKey($decoded_id);
    $cart = Session::get($cartKey, []);

    if (count($cart) == 0) {
        return response()->json([
            'status'  => 'error',
            'message' => 'Cart is empty!'
        ]);
    }

    DB::beginTransaction();

    try {
        // একই table এ আগে থেকে Pending / pending / QR / QR_Pending order থাকলে
        // নতুন order submit হবে না
        $pendingOrQrOrder = Order::where('table_id', $decoded_id)
            ->where(function ($query) {
                $query->whereRaw(
                    "REPLACE(REPLACE(LOWER(TRIM(status)), '-', '_'), ' ', '_') IN (?, ?, ?, ?, ?)",
                    ['pending', 'qr', 'qr_pending', 'qr_hold', 'hold']
                );
            })
            ->lockForUpdate()
            ->first();

        if ($pendingOrQrOrder) {
            DB::rollBack();

            return response()->json([
                'status'  => 'error',
                'message' => 'এই টেবিলে আগে থেকেই Pending/QR order আছে। আগের order complete না হওয়া পর্যন্ত নতুন order submit করা যাবে না।'
            ]);
        }

        $subtotal = 0;

        foreach ($cart as $item) {
            $subtotal += $item['price'] * $item['qty'];
        }

        $taxSetting = DB::table('tax_settings')->first();

        $vat_rate = $taxSetting->vat_rate ?? 0;
        $service_charge_rate = $taxSetting->service_charge ?? 0;

        $service_charge = round(($subtotal * $service_charge_rate) / 100);
        $tax = round((($subtotal + $service_charge) * $vat_rate) / 100);
        $grand_total = round($subtotal + $tax + $service_charge);

        $order = Order::withoutEvents(function () use (
            $decoded_id,
            $subtotal,
            $tax,
            $service_charge,
            $grand_total,
            $request
        ) {
            return Order::create([
                'order_number'   => 'QR-' . time(),
                'table_id'       => $decoded_id,
                'order_type'     => 'Dine-In',
                'subtotal'       => $subtotal,
                'vat_tax'        => $tax,
                'service_charge' => $service_charge,
                'grand_total'    => $grand_total,
                'due'            => $grand_total,
                'status'         => 'QR_Pending',
                'notes'          => $request->notes,
                'order_time'     => now()
            ]);
        });

        // withoutEvents() skips the Order creating hook, so ensure the public feedback token here.
        $order->ensureFeedbackToken();

        foreach ($cart as $item) {
            DB::table('order_details')->insert([
                'order_id'     => $order->id,
                'product_id'   => $item['food_id'],
                'product_name' => $item['name'],
                'quantity'     => $item['qty'],
                'price'        => $item['price'],
                'subtotal'     => $item['price'] * $item['qty'],
                'created_at'   => now(),
                'updated_at'   => now(),
            ]);
        }

        Session::forget($cartKey);

        DB::commit();

        return response()->json([
            'status'  => 'success',
            'message' => 'Order placed successfully!'
        ]);

    } catch (\Exception $e) {
        DB::rollBack();

        return response()->json([
            'status'  => 'error',
            'message' => $e->getMessage()
        ]);
    }
}

    public function addToCart(Request $request)
    {
        $decoded_id = $this->decodeTableId($request->table_id);
        $cartKey = $this->getCartKey($decoded_id);
        $cart = Session::get($cartKey, []);

        $food = FoodItem::find($request->food_id);
        if (!$food) return response()->json(['status' => 'error', 'message' => 'Food not found']);

        $price = $food->discount_price > 0 ? $food->discount_price : $food->base_price;

        if (isset($cart[$food->id])) {
            $cart[$food->id]['qty'] += 1;
        } else {
            $cart[$food->id] = [
                'food_id' => $food->id,
                'name' => $food->name,
                'qty' => 1,
                'price' => $price,
                'image' => $food->main_image
            ];
        }

        Session::put($cartKey, $cart);
        return response()->json(['status' => 'success', 'cart_count' => count($cart)]);
    }

    public function updateCartQty(Request $request)
    {
        $decoded_id = $this->decodeTableId($request->table_id);
        $cartKey = $this->getCartKey($decoded_id);
        $cart = Session::get($cartKey, []);

        if (isset($cart[$request->food_id])) {
            if ($request->action == 'plus') {
                $cart[$request->food_id]['qty'] += 1;
            } elseif ($request->action == 'minus') {
                if ($cart[$request->food_id]['qty'] > 1) {
                    $cart[$request->food_id]['qty'] -= 1;
                } else {
                    unset($cart[$request->food_id]);
                }
            }
            Session::put($cartKey, $cart);
        }
        return response()->json(['status' => 'success']);
    }

    public function order($table_id)
    {
        $decoded_id = $this->decodeTableId($table_id);

        // Updated Logic: Order Completed hobar 5 minutes por hide hoye jabe
        $orders = Order::with(['orderDetails', 'review'])
                    ->where('table_id', $decoded_id)
                    ->where('order_number', 'like', 'QR-%')
                    ->where(function ($query) {
                        $query->where('status', '!=', 'Completed')
                              ->orWhere(function ($q) {
                                  $q->where('status', 'Completed')
                                    ->where('updated_at', '>=', now()->subMinutes(5));
                              });
                    })
                    ->orderBy('id', 'desc')
                    ->get();

        $orders->each(function ($order) {
            $order->ensureFeedbackToken();
        });

        return view('order', compact('table_id', 'decoded_id', 'orders'));
    }

    public function feedbackForm($token)
    {
        // Resolve the feedback page by order token. We may load the Waiter model,
        // but we intentionally never load App\Models\User here because this QR
        // website does not require Spatie permissions for the public feedback flow.
        $order = Order::with('waiter')
            ->where('feedback_token', $token)
            ->firstOrFail();

        // Prefer the waiter name assigned to the order. If no waiter is assigned,
        // read the creator name directly from the users table (no User model load).
        $serverName = optional($order->waiter)->name;

        if (blank($serverName) && !empty($order->user_id)) {
            $serverName = DB::table('users')
                ->where('id', $order->user_id)
                ->value('name');
        }

        $existingFeedback = Review::where('order_id', $order->id)->first();
        $feedbackSubmitted = $existingFeedback
            && !is_null($existingFeedback->overall_experience_rating);

        return view('feedback', compact('order', 'feedbackSubmitted', 'serverName'));
    }

    public function submitFeedback(Request $request, $token)
    {
        // Resolve the secure public token to one order, then save only by order_id.
        $order = Order::where('feedback_token', $token)->firstOrFail();

        $existingFeedback = Review::where('order_id', $order->id)->first();
        if ($existingFeedback && !is_null($existingFeedback->overall_experience_rating)) {
            return redirect()->route('feedback.form', ['token' => $token])
                ->with('feedback_info', 'Feedback for this order has already been submitted.');
        }

        $validated = $request->validate([
            'server_name'               => 'nullable|string|max:255',
            'food_rating'               => 'required|integer|between:1,4',
            'service_rating'            => 'required|integer|between:1,4',
            'cleanliness_rating'        => 'required|integer|between:1,4',
            'atmosphere_rating'         => 'required|integer|between:1,4',
            'value_rating'              => 'required|integer|between:1,4',
            'overall_experience_rating' => 'required|integer|between:1,4',
            'comment'                   => 'nullable|string|max:2000',
            'heard_from'                => 'nullable|array',
            'heard_from.*'              => 'in:family_friends,social_media,passing_by',
            'guest_name'                => 'nullable|string|max:255',
            'guest_email'               => 'nullable|email|max:255',
            'guest_phone'               => 'nullable|string|max:30',
        ]);

        $ratingLabels = [1 => 'Poor', 2 => 'Fair', 3 => 'Good', 4 => 'Great'];
        $summaryParts = [
            'Food: ' . $ratingLabels[$validated['food_rating']],
            'Service: ' . $ratingLabels[$validated['service_rating']],
            'Cleanliness: ' . $ratingLabels[$validated['cleanliness_rating']],
            'Atmosphere: ' . $ratingLabels[$validated['atmosphere_rating']],
            'Value: ' . $ratingLabels[$validated['value_rating']],
            'Overall Experience: ' . $ratingLabels[$validated['overall_experience_rating']],
        ];

        if (!empty($validated['server_name'])) {
            $summaryParts[] = 'Server: ' . $validated['server_name'];
        }

        Review::updateOrCreate(
            ['order_id' => $order->id],
            [
                'rating'                    => $validated['overall_experience_rating'],
                'food_rating'               => $validated['food_rating'],
                'service_rating'            => $validated['service_rating'],
                'cleanliness_rating'        => $validated['cleanliness_rating'],
                'atmosphere_rating'         => $validated['atmosphere_rating'],
                'value_rating'              => $validated['value_rating'],
                'overall_experience_rating' => $validated['overall_experience_rating'],
                'review'                    => implode(' | ', $summaryParts),
                'comment'                   => $validated['comment'] ?? null,
                'heard_from'                => json_encode(array_values($validated['heard_from'] ?? [])),
                'guest_name'                => $validated['guest_name'] ?? null,
                'guest_email'               => $validated['guest_email'] ?? null,
                'guest_phone'               => $validated['guest_phone'] ?? null,
            ]
        );

        return redirect()->route('feedback.form', ['token' => $token])
            ->with('feedback_success', 'Thank you for your time and input. We hope to see you soon again!');
    }

    public function callWaiter(Request $request)
    {
        $decoded_id = $this->decodeTableId($request->table_id);

        DB::table('waiter_calls')->insert([
            'table_id' => $decoded_id,
            'status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json(['status' => 'success']);
    }

    // New Method: Review details submit handling via AJAX
   // New Method: Review details submit handling via AJAX
    public function submitReview(Request $request)
    {
        $request->validate([
            'order_id' => 'required|exists:orders,id',
            'rating'   => 'required|integer|min:1|max:5', // রেটিং ভ্যালিডেশন
            'review'   => 'required|string|max:1000'
        ]);

        Review::create([
            'order_id' => $request->order_id,
            'rating'   => $request->rating,  // রেটিং সেভ হচ্ছে
            'review'   => $request->review
        ]);

        return response()->json(['status' => 'success', 'message' => 'Thank you for your review!']);
    }
}
