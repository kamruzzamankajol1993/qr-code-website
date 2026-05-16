@php
    // সেশন থেকে ডাটা নিয়ে কার্টের আইটেম গোনা হচ্ছে
    $decoded_id = base64_decode($table_id ?? '');
    $cartCount = count(session('web_cart_table_' . $decoded_id, []));
@endphp

<header class="rapp-header">
    <div class="rapp-header-inner d-flex align-items-center justify-content-between px-3 h-100">
      <div class="rapp-logo d-flex align-items-center gap-2">
        <div class="rapp-logo-icon">🌿</div>
        <div>
          <div class="rapp-logo-name">Progga</div>
          <div class="rapp-logo-tag">Nature Dining</div>
        </div>
      </div>
      <div class="d-flex align-items-center gap-2">
        <a href="{{ url('cart_page/'.$table_id) }}" class="rapp-header-btn" title="My Cart">
          <i class="bi bi-bag-fill"></i>
          <span class="rapp-cart-badge" style="{{ $cartCount == 0 ? 'display:none;' : '' }}">{{ $cartCount }}</span>
        </a>
      </div>
    </div>
</header>
