<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\FoodItem;
use App\Models\FoodCategory;
use App\Models\Order;
use App\Models\OrderDetail;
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
                                 ->take(12)
                                 ->get();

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

    // আপনার রিকোয়ারমেন্ট অনুযায়ী categoryWiseProducts মেথড (১২ পেজিনেশন সহ)
    public function categoryWiseProducts(Request $request, $category_id, $table_id)
    {
        $decoded_id = $this->decodeTableId($table_id);

        $category = FoodCategory::where('id', $category_id)->where('status', 1)->firstOrFail();

        // নির্দিষ্ট ক্যাটাগরির প্রোডাক্টগুলো প্যাজিনেট (প্রতি স্ক্রোলে ১২টি আইটেম আসবে)
        $foodItems = $category->foodItems()->where('is_available', 1)->paginate(12);

        return view('category-wise-products', compact('category', 'foodItems', 'table_id', 'decoded_id'));
    }

    // ==========================================
    // QR Web Cart & Order Logic
    // ==========================================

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
        $service_charge_rate = $taxSetting->service_charge ?? 0; // সার্ভিস চার্জ রেট আনা হলো

        $vat_amount = ($subtotal * $vat_rate) / 100;
        $service_amount = ($subtotal * $service_charge_rate) / 100; // সার্ভিস চার্জ হিসাব

        $grand_total = $subtotal + $vat_amount + $service_amount; // গ্র্যান্ড টোটালে যোগ করা হলো

        return view('cart', compact('table_id', 'decoded_id', 'cart', 'subtotal', 'vat_rate', 'vat_amount', 'service_charge_rate', 'service_amount', 'grand_total'));
    }

    public function checkout(Request $request)
    {
        $decoded_id = $this->decodeTableId($request->table_id);
        $cartKey = $this->getCartKey($decoded_id);
        $cart = Session::get($cartKey, []);

        if (count($cart) == 0) {
            return response()->json(['status' => 'error', 'message' => 'Cart is empty!']);
        }

        \Illuminate\Support\Facades\DB::beginTransaction();
        try {
            $subtotal = 0;
            foreach ($cart as $item) {
                $subtotal += $item['price'] * $item['qty'];
            }

            $taxSetting = \Illuminate\Support\Facades\DB::table('tax_settings')->first();
            $vat_rate = $taxSetting->vat_rate ?? 0;
            $service_charge_rate = $taxSetting->service_charge ?? 0;

            $tax = ($subtotal * $vat_rate) / 100;
            // সার্ভিস চার্জ হিসাব করা হলো
            $service_charge = ($subtotal * $service_charge_rate) / 100;
            $grand_total = $subtotal + $tax + $service_charge;

            $order = Order::withoutEvents(function () use ($decoded_id, $subtotal, $tax, $service_charge, $grand_total, $request) {
                return Order::create([
                    'order_number' => 'QR-' . time(),
                    'table_id'     => $decoded_id,
                    'order_type'   => 'Dine-In',
                    'subtotal'     => $subtotal,
                    'vat_tax'      => $tax,
                    'service_charge'=> $service_charge, // ডাটাবেজে যোগ করা হলো
                    'grand_total'  => $grand_total,
                    'due'          => $grand_total,
                    'status'       => 'QR_Pending',
                    'notes'        => $request->notes,
                    'order_time'   => now()
                ]);
            });

            // DB::table ব্যবহার করা হলো যেন কোনো ফিল্ড মিস না যায়
            foreach ($cart as $item) {
                \Illuminate\Support\Facades\DB::table('order_details')->insert([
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
            \Illuminate\Support\Facades\DB::commit();

            return response()->json(['status' => 'success', 'message' => 'Order placed successfully!']);
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\DB::rollBack();
            return response()->json(['status' => 'error', 'message' => $e->getMessage()]);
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

        /** * এখানে ফিল্টার করা হয়েছে যাতে শুধুমাত্র ওয়েবসাইট থেকে করা (QR-)
         * এবং এই নির্দিষ্ট টেবিলের অর্ডারগুলোই দেখা যায়।
         */
        $orders = Order::with('orderDetails')
                    ->where('table_id', $decoded_id)
                    ->where('order_number', 'like', 'QR-%') // শুধুমাত্র ওয়েব অর্ডার ফিল্টার
                    ->orderBy('id', 'desc')
                    ->get();

        return view('order', compact('table_id', 'decoded_id', 'orders'));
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
}
