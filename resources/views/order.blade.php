@extends('master')

@section('title')
    Order History
@endsection

@section('body')
<main class="rapp-main" style="padding-top: calc(var(--header-h) + 14px);">
    <div class="rapp-olist-wrap">

      @forelse($orders as $order)
      <div class="rapp-olist-card">
        <div class="rapp-olist-head">
          <div class="rapp-olist-num">#{{ $order->order_number }}</div>

          @php
            // Determine status class and text for UI
            $statusClass = strtolower($order->status);
            $displayStatus = $order->status;

            if($order->status == 'QR_Pending') {
                $statusClass = 'preparing';
                $displayStatus = 'Waiting for Approval';
            } elseif($order->status == 'Pending') {
                $statusClass = 'preparing';
                $displayStatus = 'Pending';
            } elseif($order->status == 'Cooking') {
                $statusClass = 'preparing';
                $displayStatus = 'Cooking';
            } elseif($order->status == 'Completed') {
                $statusClass = 'delivered';
                $displayStatus = 'Completed';
            } elseif($order->status == 'Cancelled') {
                $statusClass = 'cancelled';
                $displayStatus = 'Cancelled';
            }
          @endphp

          <span class="rapp-olist-status {{ $statusClass }}">
            <i class="bi bi-clock-fill"></i> {{ $displayStatus }}
          </span>
        </div>

        <div class="rapp-olist-meta">
          <div class="rapp-olist-meta-item">
            <i class="bi bi-calendar3"></i> {{ \Carbon\Carbon::parse($order->order_time)->format('M d, Y · h:i A') }}
          </div>
          <div class="rapp-olist-meta-item">
            <i class="bi bi-layout-wtf"></i> Table: {{ $decoded_id }}
          </div>
        </div>

        <div class="rapp-olist-items">
          @foreach($order->orderDetails as $item)
          <div class="rapp-olist-item-row">
            <div class="rapp-olist-item-thumb">
              {{-- Fallback icon if image is not present --}}
              <span class="rapp-olist-item-thumb-fallback">🍛</span>
            </div>
            <div class="rapp-olist-item-info">
              <div class="rapp-olist-item-name">{{ $item->product_name }}</div>
              <div class="rapp-olist-item-sub">x{{ $item->quantity }} &nbsp;·&nbsp; {{ $restaurantSettingCurrency ?? '৳' }}{{ number_format($item->price, 2) }} each</div>
            </div>
            <div class="rapp-olist-item-line">{{ $restaurantSettingCurrency ?? '৳' }}{{ number_format($item->subtotal, 2) }}</div>
          </div>
          @endforeach
        </div>

        @if($order->notes)
        <div class="rapp-olist-note">
          <i class="bi bi-chat-quote"></i>&nbsp;{{ $order->notes }}
        </div>
        @endif

        {{-- ==========================================
             নতুন যোগ করা বিল ব্রেকডাউন সেকশন
             ========================================== --}}
        <div class="rapp-olist-breakdown" style="padding: 12px 15px; border-top: 1px solid #f0f0f0; font-size: 13px; background: #fafafa;">
            <div class="d-flex justify-content-between mb-1">
                <span class="text-muted">Subtotal</span>
                <span style="font-weight: 500;">{{ $restaurantSettingCurrency ?? '৳' }}{{ number_format($order->subtotal, 2) }}</span>
            </div>
            <div class="d-flex justify-content-between mb-1">
                <span class="text-muted">VAT</span>
                <span style="font-weight: 500;">{{ $restaurantSettingCurrency ?? '৳' }}{{ number_format($order->vat_tax, 2) }}</span>
            </div>
            {{-- সার্ভিস চার্জ যদি ০ এর বেশি হয় তবেই দেখাবে --}}
            @if($order->service_charge > 0)
            <div class="d-flex justify-content-between mb-1">
                <span class="text-muted">Service Charge</span>
                <span style="font-weight: 500;">{{ $restaurantSettingCurrency ?? '৳' }}{{ number_format($order->service_charge, 2) }}</span>
            </div>
            @endif
        </div>

        <div class="rapp-olist-footer">
          <div>
            <div class="rapp-olist-total-lbl">Total Amount</div>
            <div class="rapp-olist-total-amt">{{ $restaurantSettingCurrency ?? '৳' }}{{ number_format($order->grand_total, 2) }}</div>
          </div>
        </div>
      </div>
      @empty
      <div class="px-3 py-5 text-center text-muted">
          <i class="bi bi-receipt" style="font-size: 3rem; opacity: 0.2;"></i>
          <p class="mt-3">No orders found for this table yet.</p>
          <a href="{{ url('menu_page/'.$table_id) }}" class="btn rapp-btn-primary btn-sm mt-2">Browse Menu</a>
      </div>
      @endforelse

    </div>
</main>
@endsection

@section('script')
<script>
    // Additional scripts for the order page can be placed here
</script>
@endsection
