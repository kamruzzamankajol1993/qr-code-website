<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
  <meta name="theme-color" content="#152219">
  <meta name="csrf-token" content="{{ csrf_token() }}">

  <title>@yield('title') - Progga Nature Dining</title>

  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Nunito:wght@400;500;600;700;800;900&family=Playfair+Display:wght@700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="{{ asset('/') }}public/front/assets/css/app-style.css">
</head>
<body>
<div class="rapp-shell">

  @if(Route::currentRouteName() === 'menu_page')
    @include('include.menuheader')
  @elseif(Route::currentRouteName() === 'cart_page')
    @include('include.cartheader')
  @elseif(Route::currentRouteName() === 'order_page')
    @include('include.orderheader')
  @elseif(Route::currentRouteName() === 'category_wise_products')
    @include('include.menuheader')
  @else
    @include('include.header')
  @endif

  @yield('body')

  <button class="rapp-waiter-fab" type="button" id="btnCallWaiterGlobal">
    <i class="bi bi-bell-fill"></i>
    Call Waiter
  </button>

  @include('include.footer')

</div>

<a href="#catOffcanvas" class="rapp-cat-fab" title="Browse Categories">
  <i class="bi bi-grid-fill"></i>
  Categories
</a>

<div class="rapp-cat-offcanvas" id="catOffcanvas">
  <div class="rapp-cat-oc-handle"></div>
  <div class="rapp-cat-oc-header">
    <div>
      <div class="rapp-cat-oc-title">Browse Categories</div>
      <div class="rapp-cat-oc-sub">Tap a category to explore</div>
    </div>
    <a href="#close" class="rapp-cat-oc-close"><i class="bi bi-x-lg"></i></a>
  </div>
  <div class="rapp-cat-oc-body">
    <a href="{{ url('menu_page/'.$table_id) }}" class="rapp-cat-oc-item" data-cat-id="0">
      <div class="rapp-cat-oc-emoji">🍽️</div>
      <div class="rapp-cat-oc-info">
        <div class="rapp-cat-oc-name">All Items</div>
      </div>
      <i class="bi bi-chevron-right rapp-cat-oc-arrow"></i>
    </a>

    @foreach($globalCategories as $cat)
    <a href="{{ url('category_wise_products/'.$cat->id.'/'.$table_id) }}" class="rapp-cat-oc-item" data-cat-id="{{ $cat->id }}">
      <div class="rapp-cat-oc-emoji">
          @if($cat->image)
            <img src="{{ $restaurantSettingappLink ? rtrim($restaurantSettingappLink, '/') . '/public/uploads/categories/' . $cat->image : asset('public/uploads/categories/' . $cat->image) }}" style="width: 32px; height: 32px; object-fit: cover; border-radius: 50%;">
          @else
            🍛
          @endif
      </div>
      <div class="rapp-cat-oc-info">
        <div class="rapp-cat-oc-name">{{ $cat->name }}</div>
        <div class="rapp-cat-oc-count">{{ $cat->foodItems->count() }} items</div>
      </div>
      <i class="bi bi-chevron-right rapp-cat-oc-arrow"></i>
    </a>
    @endforeach

  </div>
</div>
<a href="#close" class="rapp-cat-backdrop" id="catBackdrop"></a>

<div class="rapp-toast" id="rappToast">
  <div class="rapp-toast-inner">
    <span class="rapp-toast-icon">🔔</span>
    <div>
      <div class="rapp-toast-title">Waiter Notified!</div>
      <div class="rapp-toast-sub">Your waiter will be with you shortly.</div>
    </div>
  </div>
</div>

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script>
    // AJAX CSRF Token Setup
    $.ajaxSetup({
        headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') }
    });

    // Current Table ID
    const currentTableId = "{{ $table_id ?? '' }}";

    // 1. Add to Cart (From Home/Menu/Category Pages)
    $(document).on('click', '.rapp-add-btn', function() {
        let card = $(this).closest('.rapp-food-card');
        let foodId = card.data('food-id');

        if(!foodId) return alert('Food ID missing! Please add data-food-id to the card.');

        // Disable button temporarily to prevent multiple clicks
        let btn = $(this);
        btn.prop('disabled', true).html('...');

        $.post("{{ url('/add-to-cart') }}", { table_id: currentTableId, food_id: foodId }, function(res) {
            btn.prop('disabled', false).html('+');
            if(res.status === 'success') {
               // আগের কোড:
// $('.rapp-cart-badge').text(res.cart_count);
// $('.rapp-nav-badge').text(res.cart_count);

// নতুন আপডেট করা কোড:
$('.rapp-cart-badge').text(res.cart_count).show();
$('.rapp-nav-badge').text(res.cart_count).show();

                // Show Success Toast
                $('#rappToast .rapp-toast-icon').text('🛒');
                $('#rappToast .rapp-toast-title').text('Added to Cart');
                $('#rappToast .rapp-toast-sub').text('Item successfully added.');
                $('#rappToast').addClass('show');
                setTimeout(() => $('#rappToast').removeClass('show'), 3000);
            }
        }).fail(function() {
            btn.prop('disabled', false).html('+');
            alert('Failed to add item. Please try again.');
        });
    });

    // 2. Cart Page: Update Quantity (+ / -)
    $(document).on('click', '.update-qty-btn', function() {
        let foodId = $(this).data('id');
        let action = $(this).data('action');

        let btn = $(this);
        btn.prop('disabled', true);

        $.post("{{ url('/update-cart-qty') }}", { table_id: currentTableId, food_id: foodId, action: action }, function(res) {
            if(res.status === 'success') {
                location.reload(); // Reload to update totals perfectly
            }
        }).fail(function() {
            btn.prop('disabled', false);
        });
    });

    // 3. Cart Page: Place Order
    $(document).on('click', '#btnPlaceOrder', function() {
        let notes = $('#cartNotes').val();
        let btn = $(this);

        btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Placing Order...');

        $.post("{{ url('/checkout-web') }}", { table_id: currentTableId, notes: notes }, function(res) {
            if(res.status === 'success') {
                window.location.href = "{{ url('/order_page') }}/" + currentTableId;
            } else {
                alert(res.message);
                btn.prop('disabled', false).html('<i class="bi bi-check-circle-fill"></i> Place Order');
            }
        }).fail(function() {
            alert('Something went wrong. Please try again.');
            btn.prop('disabled', false).html('<i class="bi bi-check-circle-fill"></i> Place Order');
        });
    });

    // 4. Call Waiter (From anywhere in the app)
    $(document).on('click', '.rapp-waiter-fab, #btnCallWaiter, #btnCallWaiterGlobal', function() {
        let btn = $(this);
        let originalHtml = btn.html();

        btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> ...');

        $.post("{{ url('/call-waiter') }}", { table_id: currentTableId }, function(res) {
            btn.prop('disabled', false).html(originalHtml);
            if(res.status === 'success') {
                $('#rappToast .rapp-toast-icon').text('🔔');
                $('#rappToast .rapp-toast-title').text('Waiter Notified!');
                $('#rappToast .rapp-toast-sub').text('Your waiter will be with you shortly.');
                $('#rappToast').addClass('show');
                setTimeout(() => $('#rappToast').removeClass('show'), 4000);
            }
        }).fail(function() {
            btn.prop('disabled', false).html(originalHtml);
            alert('Failed to call waiter. Check your connection.');
        });
    });
</script>
@yield('script')
</body>
</html>
